<?php

namespace BrainShahriar\LlmGateway\Providers;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Data\Message;
use BrainShahriar\LlmGateway\Data\TokenUsage;
use BrainShahriar\LlmGateway\Exceptions\ContentFilteredException;
use BrainShahriar\LlmGateway\Exceptions\InvalidConfigurationException;
use BrainShahriar\LlmGateway\Exceptions\ProviderException;
use BrainShahriar\LlmGateway\Providers\Concerns\InteractsWithHttp;
use BrainShahriar\LlmGateway\Support\ServerSentEvents;
use Generator;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * OpenAI Chat Completions, and any OpenAI-compatible API (set 'base_url').
 *
 * A driver speaks HTTP to one vendor and nothing else. Retries, circuit
 * breaking, fallback and logging are decorators added by LlmManager.
 */
final class OpenAiProvider implements LlmProvider
{
    use InteractsWithHttp;

    private string $key;

    private string $baseUrl;

    private ?string $model;

    private int $timeout;

    /**
     * @param  array<string, mixed>  $config  the provider's block from config/llm.php
     */
    public function __construct(array $config, private string $name = 'openai')
    {
        $this->key = self::requireString($config, 'key', $name, 'Set OPENAI_API_KEY in your .env file.');
        $this->baseUrl = rtrim(is_string($config['base_url'] ?? null) ? $config['base_url'] : 'https://api.openai.com/v1', '/');
        $this->model = is_string($config['model'] ?? null) && $config['model'] !== '' ? $config['model'] : null;
        $this->timeout = is_numeric($config['timeout'] ?? null) ? (int) $config['timeout'] : 30;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function generate(LlmRequest $request): LlmResponse
    {
        $model = $this->model($request);

        $response = $this->send(fn () => $this->http()->post(
            $this->baseUrl.'/chat/completions',
            $this->payload($request, $model, stream: false),
        ));

        $this->throwIfFailed($response);

        $data = $response->json();

        if (! is_array($data)) {
            throw new ProviderException("[{$this->name}] returned a body that is not JSON.", $response->status(), $this->name);
        }

        $message = $data['choices'][0]['message'] ?? [];
        $content = $message['content'] ?? null;

        if (! is_string($content) || $content === '') {
            $this->throwForMissingContent($message, $data['choices'][0]['finish_reason'] ?? null, $response->status());
        }

        return new LlmResponse(
            content: $content,
            model: is_string($data['model'] ?? null) ? $data['model'] : $model,
            provider: $this->name,
            usage: new TokenUsage(
                (int) ($data['usage']['prompt_tokens'] ?? 0),
                (int) ($data['usage']['completion_tokens'] ?? 0),
            ),
            raw: $data,
        );
    }

    public function stream(LlmRequest $request): Generator
    {
        $model = $this->model($request);

        $response = $this->send(fn () => $this->http()
            ->withOptions(['stream' => true])
            ->post($this->baseUrl.'/chat/completions', $this->payload($request, $model, stream: true)));

        $this->throwIfFailed($response);

        $content = '';
        $usage = TokenUsage::zero();

        foreach (ServerSentEvents::data($response->toPsrResponse()->getBody()) as $data) {
            if ($data === '[DONE]') {
                break;
            }

            $chunk = json_decode($data, true);

            if (! is_array($chunk)) {
                continue;
            }

            if (isset($chunk['error'])) {
                $error = is_string($chunk['error']['message'] ?? null) ? $chunk['error']['message'] : 'unknown error';

                throw new ProviderException("[{$this->name}] stream failed: {$error}", null, $this->name);
            }

            if (is_string($chunk['model'] ?? null)) {
                $model = $chunk['model'];
            }

            // Sent once, in a final chunk, because we ask for include_usage.
            if (is_array($chunk['usage'] ?? null)) {
                $usage = new TokenUsage(
                    (int) ($chunk['usage']['prompt_tokens'] ?? 0),
                    (int) ($chunk['usage']['completion_tokens'] ?? 0),
                );
            }

            $delta = $chunk['choices'][0]['delta']['content'] ?? null;

            if (is_string($delta) && $delta !== '') {
                $content .= $delta;

                yield $delta;
            }
        }

        return new LlmResponse($content, $model, $this->name, $usage);
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->key)
            ->acceptJson()
            ->timeout($this->timeout);
    }

    private function model(LlmRequest $request): string
    {
        $model = $request->model ?? $this->model;

        if ($model === null) {
            throw new InvalidConfigurationException(
                "Provider [{$this->name}] has no model configured. Set OPENAI_MODEL in your .env file "
                .'(use a current name from the provider\'s model list) or call ->model(...).'
            );
        }

        return $model;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(LlmRequest $request, string $model, bool $stream): array
    {
        $payload = [
            'model' => $model,
            'messages' => array_map(
                fn (Message $message) => ['role' => $message->role, 'content' => $message->content],
                $request->messages,
            ),
        ];

        if ($request->temperature !== null) {
            $payload['temperature'] = $request->temperature;
        }

        // max_completion_tokens replaced max_tokens, which newer models reject.
        if ($request->maxTokens !== null) {
            $payload['max_completion_tokens'] = $request->maxTokens;
        }

        // Native JSON mode guarantees syntactically valid JSON. The schema
        // itself is still checked by StructuredGenerator, which works the same
        // way for every provider.
        if ($request->jsonSchema !== null) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        if ($stream) {
            $payload['stream'] = true;
            $payload['stream_options'] = ['include_usage' => true];
        }

        return $payload;
    }

    /**
     * A 200 with no content is never returned as an empty string: a silent
     * empty answer is the worst failure mode there is.
     *
     * @param  array<string, mixed>  $message
     */
    private function throwForMissingContent(array $message, mixed $finishReason, int $status): never
    {
        if (is_string($message['refusal'] ?? null) || $finishReason === 'content_filter') {
            $reason = is_string($message['refusal'] ?? null) ? $message['refusal'] : 'content_filter';

            throw new ContentFilteredException("[{$this->name}] declined to answer: {$reason}", $reason, $this->name);
        }

        $reason = is_string($finishReason) ? $finishReason : 'unknown';

        throw new ProviderException("[{$this->name}] returned no content (finish_reason: {$reason}).", $status, $this->name);
    }
}
