<?php

namespace BrainShahriar\LlmGateway;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Data\Message;
use BrainShahriar\LlmGateway\Exceptions\LlmException;
use BrainShahriar\LlmGateway\Exceptions\MissingPromptVariableException;
use BrainShahriar\LlmGateway\Exceptions\PromptNotFoundException;
use BrainShahriar\LlmGateway\Jobs\GenerateLlmResponse;
use BrainShahriar\LlmGateway\Models\Prompt;
use BrainShahriar\LlmGateway\Models\PromptVersion;
use BrainShahriar\LlmGateway\StructuredOutput\StructuredGenerator;
use Generator;
use Illuminate\Foundation\Bus\PendingDispatch;

/**
 * The fluent builder behind Llm::prompt() and Llm::raw(). It only collects
 * options; nothing is sent until generate(), stream() or queue().
 *
 *   Llm::prompt('support.reply')
 *       ->with(['customer' => $name, 'issue' => $text])
 *       ->asJson($schema)
 *       ->generate();
 */
class PendingLlmRequest
{
    private ?string $promptKey = null;

    private ?string $rawText = null;

    private ?string $system = null;

    /** @var array<string, mixed> */
    private array $variables = [];

    private ?string $provider = null;

    private ?string $model = null;

    private ?float $temperature = null;

    private ?int $maxTokens = null;

    /** @var array<string, mixed> */
    private array $metadata = [];

    /** @var array<string, mixed>|null */
    private ?array $schema = null;

    private ?string $queue = null;

    public function __construct(private LlmManager $manager) {}

    /**
     * Use the active version of a stored prompt template.
     */
    public function prompt(string $key): static
    {
        $this->promptKey = $key;
        $this->rawText = null;

        return $this;
    }

    /**
     * Send this text as-is, skipping templates entirely.
     */
    public function raw(string $text): static
    {
        $this->rawText = $text;
        $this->promptKey = null;

        return $this;
    }

    /**
     * A system message. Overrides one stored with the prompt version.
     */
    public function system(string $text): static
    {
        $this->system = $text;

        return $this;
    }

    /**
     * Values for the template's {{ placeholders }}. Merged across calls.
     *
     * @param  array<string, mixed>  $variables
     */
    public function with(array $variables): static
    {
        $this->variables = array_merge($this->variables, $variables);

        return $this;
    }

    /**
     * Use this provider for this call instead of the default.
     */
    public function using(string $provider): static
    {
        $this->provider = $provider;

        return $this;
    }

    public function model(string $model): static
    {
        $this->model = $model;

        return $this;
    }

    public function temperature(float $temperature): static
    {
        $this->temperature = $temperature;

        return $this;
    }

    public function maxTokens(int $maxTokens): static
    {
        $this->maxTokens = $maxTokens;

        return $this;
    }

    /**
     * Free-form data carried into the log row (e.g. a ticket ID).
     *
     * @param  array<string, mixed>  $metadata
     */
    public function meta(array $metadata): static
    {
        $this->metadata = array_merge($this->metadata, $metadata);

        return $this;
    }

    /**
     * Require JSON output matching this JSON Schema. The output is validated,
     * and the model is asked to correct itself when it does not match.
     *
     * @param  array<string, mixed>  $schema
     */
    public function asJson(array $schema): static
    {
        $this->schema = $schema;

        return $this;
    }

    /**
     * The queue for ->queue(). Defaults to config('llm.queue.name').
     */
    public function onQueue(string $queue): static
    {
        $this->queue = $queue;

        return $this;
    }

    public function generate(): LlmResponse
    {
        $request = $this->toRequest();
        $provider = $this->manager->driver($this->provider);

        if ($this->schema !== null) {
            return (new StructuredGenerator)->generate(
                $provider,
                $request,
                $this->schema,
                (int) $this->config('llm.structured.max_attempts', 3),
            );
        }

        return $provider->generate($request);
    }

    /**
     * @return Generator<int, string, mixed, LlmResponse|null>
     */
    public function stream(): Generator
    {
        if ($this->schema !== null) {
            throw new LlmException('->asJson() cannot be combined with ->stream(): a schema can only be checked once the whole answer has arrived.');
        }

        return $this->manager->driver($this->provider)->stream($this->toRequest());
    }

    /**
     * Generate on the queue instead of during this HTTP request. The result
     * goes to $handlerClass: an invokable class, NOT a closure (closures
     * cannot be serialised onto a queue). It is built by the container with
     * $handlerArgs as named constructor arguments, then called as
     * $handler(LlmResponse $response, LlmRequest $request).
     *
     * The template is rendered now, so the job uses the prompt version that
     * was active when it was queued.
     *
     * @param  class-string  $handlerClass
     * @param  array<string, mixed>  $handlerArgs  must be serialisable: scalars, arrays, IDs
     */
    public function queue(string $handlerClass, array $handlerArgs = []): PendingDispatch
    {
        if (! class_exists($handlerClass) || ! method_exists($handlerClass, '__invoke')) {
            throw new LlmException("Result handler [{$handlerClass}] must be an invokable class (one with an __invoke method). Closures cannot be queued.");
        }

        $job = new GenerateLlmResponse($this->toRequest(), $this->provider, $handlerClass, $handlerArgs, $this->schema);

        // Never hardcode a queue or connection in a package: null means the
        // app's own defaults.
        $connection = $this->config('llm.queue.connection');
        $queue = $this->queue ?? $this->config('llm.queue.name');

        if (is_string($connection) && $connection !== '') {
            $job->onConnection($connection);
        }

        if (is_string($queue) && $queue !== '') {
            $job->onQueue($queue);
        }

        return new PendingDispatch($job);
    }

    /**
     * Build the immutable request this builder describes.
     */
    public function toRequest(): LlmRequest
    {
        $renderer = new PromptRenderer;
        $metadata = $this->metadata;
        $system = $this->system;

        if ($this->promptKey !== null) {
            $version = $this->activeVersion($this->promptKey);
            $storedSystem = $version->metadata['system'] ?? null;
            $systemTemplate = $system === null && is_string($storedSystem) ? $storedSystem : null;

            // Check the template and the stored system prompt together, so
            // one error names every missing variable.
            $missing = $renderer->missing($version->template."\n".($systemTemplate ?? ''), $this->variables);

            if ($missing !== []) {
                throw new MissingPromptVariableException($missing);
            }

            $user = $renderer->render($version->template, $this->variables);

            if ($systemTemplate !== null) {
                $system = $renderer->render($systemTemplate, $this->variables);
            }

            $metadata['prompt_key'] = $this->promptKey;
            $metadata['prompt_version'] = $version->version;
        } elseif ($this->rawText !== null) {
            $user = $this->rawText;
        } else {
            throw new LlmException('Nothing to send. Start with Llm::prompt($key) or Llm::raw($text).');
        }

        $messages = $system === null ? [] : [Message::system($system)];
        $messages[] = Message::user($user);

        return new LlmRequest(
            messages: $messages,
            model: $this->model,
            temperature: $this->temperature,
            maxTokens: $this->maxTokens,
            jsonSchema: $this->schema,
            metadata: $metadata,
        );
    }

    private function activeVersion(string $key): PromptVersion
    {
        $prompt = Prompt::findByKey($key);

        if ($prompt === null) {
            throw new PromptNotFoundException("No prompt with key [{$key}]. Create one with: php artisan llm:prompt:create {$key} --from=path/to/template.txt");
        }

        $version = $prompt->activeVersion();

        if ($version === null) {
            throw new PromptNotFoundException("Prompt [{$key}] has no active version. Activate one with: php artisan llm:prompt:activate {$key} <version>");
        }

        return $version;
    }

    private function config(string $key, mixed $default = null): mixed
    {
        return $this->manager->getContainer()->make('config')->get($key, $default);
    }
}
