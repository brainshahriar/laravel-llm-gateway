<?php

namespace BrainShahriar\LlmGateway\Testing;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Data\TokenUsage;
use BrainShahriar\LlmGateway\LlmManager;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\Container as ContainerContract;
use PHPUnit\Framework\Assert;
use Throwable;

use function Illuminate\Support\enum_value;

/**
 * Swapped in by Llm::fake(). Same public surface as LlmManager - including
 * prompt(), raw(), ->asJson() and ->queue() - but no HTTP, no API key, no
 * cost, and deterministic output.
 */
class FakeLlmManager extends LlmManager
{
    /** @var list<string|LlmResponse|Throwable> */
    private array $responses = [];

    /** @var list<array{provider: string, request: LlmRequest}> */
    private array $recorded = [];

    /**
     * @param  array<int, string|LlmResponse|Throwable>  $responses  answered in order;
     *                                                               a Throwable is thrown when reached
     */
    public function __construct(array $responses = [], ?ContainerContract $container = null)
    {
        parent::__construct($container ?? Container::getInstance());

        $this->push(...array_values($responses));
    }

    /**
     * Queue more canned responses.
     */
    public function push(string|LlmResponse|Throwable ...$responses): static
    {
        // PHP's union type already rejects anything else with a TypeError.
        foreach ($responses as $response) {
            $this->responses[] = $response;
        }

        return $this;
    }

    /**
     * @param  string|null  $driver
     */
    public function driver($driver = null): LlmProvider
    {
        $name = enum_value($driver);

        if (! is_string($name) || $name === '') {
            $default = $this->config->get('llm.default');
            $name = is_string($default) && $default !== '' ? $default : 'fake';
        }

        return new FakeProvider($this, $name);
    }

    /**
     * @internal called by FakeProvider
     */
    public function respond(LlmRequest $request, string $provider): LlmResponse
    {
        $this->recorded[] = ['provider' => $provider, 'request' => $request];

        $next = array_shift($this->responses);

        if ($next instanceof Throwable) {
            throw $next;
        }

        if ($next instanceof LlmResponse) {
            return $next;
        }

        return new LlmResponse($next ?? 'fake-response', 'fake-model', $provider, TokenUsage::zero());
    }

    /**
     * Every request received, in order.
     *
     * @return list<LlmRequest>
     */
    public function recorded(): array
    {
        return array_column($this->recorded, 'request');
    }

    /**
     * @param  callable(LlmRequest, string): bool  $callback  receives the request and the provider name
     */
    public function assertSent(callable $callback): void
    {
        $found = false;

        foreach ($this->recorded as $call) {
            if ($callback($call['request'], $call['provider']) === true) {
                $found = true;

                break;
            }
        }

        Assert::assertTrue($found, "No LLM request matching the callback was sent.\n".$this->summary());
    }

    public function assertSentTimes(int $times): void
    {
        $count = count($this->recorded);

        Assert::assertSame($times, $count, "Expected {$times} LLM request(s), {$count} were sent.\n".$this->summary());
    }

    public function assertNothingSent(): void
    {
        Assert::assertSame([], $this->recorded, "Expected no LLM requests.\n".$this->summary());
    }

    /**
     * Some message in some request contains the text.
     */
    public function assertSentContaining(string $needle): void
    {
        $found = false;

        foreach ($this->recorded() as $request) {
            foreach ($request->messages as $message) {
                if (str_contains($message->content, $needle)) {
                    $found = true;

                    break 2;
                }
            }
        }

        Assert::assertTrue($found, "No LLM request contained [{$needle}].\n".$this->summary());
    }

    /**
     * A request was built from the stored prompt with this key.
     */
    public function assertPromptUsed(string $key): void
    {
        $found = false;

        foreach ($this->recorded() as $request) {
            if (($request->metadata['prompt_key'] ?? null) === $key) {
                $found = true;

                break;
            }
        }

        Assert::assertTrue($found, "Prompt [{$key}] was not used.\n".$this->summary());
    }

    /**
     * What WAS sent, for failure messages.
     */
    private function summary(): string
    {
        if ($this->recorded === []) {
            return 'Nothing was sent.';
        }

        $lines = ['Requests sent:'];

        foreach ($this->recorded as $i => $call) {
            $request = $call['request'];
            $prompt = isset($request->metadata['prompt_key']) && is_string($request->metadata['prompt_key'])
                ? " prompt={$request->metadata['prompt_key']}"
                : '';

            $lines[] = sprintf('#%d provider=%s%s', $i + 1, $call['provider'], $prompt);

            foreach ($request->messages as $message) {
                $content = mb_strlen($message->content) > 200 ? mb_substr($message->content, 0, 200).'...' : $message->content;
                $lines[] = "    [{$message->role}] ".str_replace("\n", ' ', $content);
            }
        }

        return implode("\n", $lines);
    }
}
