<?php

namespace BrainShahriar\LlmGateway\Providers;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Data\Message;
use BrainShahriar\LlmGateway\Data\TokenUsage;
use BrainShahriar\LlmGateway\Exceptions\ContentFilteredException;
use BrainShahriar\LlmGateway\Exceptions\ProviderException;
use BrainShahriar\LlmGateway\Providers\Concerns\InteractsWithHttp;
use BrainShahriar\LlmGateway\Support\ServerSentEvents;
use Generator;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Google Gemini (generativelanguage.googleapis.com).
 *
 * Same rules as OpenAiProvider: no retries, no logging, same exception types.
 */
final class GeminiProvider implements LlmProvider
{
    use InteractsWithHttp;

    /**
     * finishReason values that mean "a safety or policy filter removed the
     * answer", as opposed to "the model just stopped".
     */
    private const FILTERED_REASONS = ['SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII', 'IMAGE_SAFETY'];

    private string $key;

    private string $baseUrl;

    private string $model;

    private int $timeout;

    /**
     * @param  array<string, mixed>  $config  the provider's block from config/llm.php
     */
    public function __construct(array $config, private string $name = 'gemini')
    {
        $this->key = self::requireString($config, 'key', $name, 'Set GEMINI_API_KEY in your .env file.');
        $this->model = self::requireString($config, 'model', $name, 'Set GEMINI_MODEL in your .env file.');
        $this->baseUrl = rtrim(is_string($config['base_url'] ?? null) ? $config['base_url'] : 'https://generativelanguage.googleapis.com/v1beta', '/');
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
            "{$this->baseUrl}/models/{$model}:generateContent",
            $this->payload($request),
        ));

        $this->throwIfFailed($response);

        $data = $response->json();

        if (! is_array($data)) {
            throw new ProviderException("[{$this->name}] returned a body that is not JSON.", $response->status(), $this->name);
        }

        $this->throwIfPromptBlocked($data);

        $candidate = $data['candidates'][0] ?? null;

        if (! is_array($candidate)) {
            throw new ProviderException("[{$this->name}] returned no candidates.", $response->status(), $this->name);
        }

        $content = $this->text($candidate);

        if ($content === '') {
            $this->throwForEmptyCandidate($candidate, $response->status());
        }

        return new LlmResponse(
            content: $content,
            model: is_string($data['modelVersion'] ?? null) ? $data['modelVersion'] : $model,
            provider: $this->name,
            usage: $this->usage($data),
            raw: $data,
        );
    }

    public function stream(LlmRequest $request): Generator
    {
        $model = $this->model($request);

        $response = $this->send(fn () => $this->http()
            ->withOptions(['stream' => true])
            ->post("{$this->baseUrl}/models/{$model}:streamGenerateContent?alt=sse", $this->payload($request)));

        $this->throwIfFailed($response);

        $content = '';
        $usage = TokenUsage::zero();
        $lastCandidate = [];

        foreach (ServerSentEvents::data($response->toPsrResponse()->getBody()) as $data) {
            $chunk = json_decode($data, true);

            if (! is_array($chunk)) {
                continue;
            }

            $this->throwIfPromptBlocked($chunk);

            if (is_string($chunk['modelVersion'] ?? null)) {
                $model = $chunk['modelVersion'];
            }

            // Each chunk carries the running total, so the last one wins.
            if (is_array($chunk['usageMetadata'] ?? null)) {
                $usage = $this->usage($chunk);
            }

            $candidate = $chunk['candidates'][0] ?? null;

            if (! is_array($candidate)) {
                continue;
            }

            $lastCandidate = $candidate;
            $text = $this->text($candidate);

            if ($text !== '') {
                $content .= $text;

                yield $text;
            }
        }

        if ($content === '') {
            $this->throwForEmptyCandidate($lastCandidate, $response->status());
        }

        return new LlmResponse($content, $model, $this->name, $usage);
    }

    private function http(): PendingRequest
    {
        return Http::withHeaders(['x-goog-api-key' => $this->key])
            ->acceptJson()
            ->timeout($this->timeout);
    }

    private function model(LlmRequest $request): string
    {
        // Accept both "gemini-x" and "models/gemini-x".
        return preg_replace('#^models/#', '', $request->model ?? $this->model) ?? $this->model;
    }

    /**
     * Map our messages to Gemini's shape:
     *  - system messages become one top-level systemInstruction
     *  - user stays 'user', assistant becomes 'model'
     *  - temperature and max tokens go in generationConfig
     *
     * @return array<string, mixed>
     */
    private function payload(LlmRequest $request): array
    {
        $system = [];
        $contents = [];

        foreach ($request->messages as $message) {
            if ($message->role === Message::SYSTEM) {
                $system[] = $message->content;

                continue;
            }

            $contents[] = [
                'role' => $message->role === Message::ASSISTANT ? 'model' : 'user',
                'parts' => [['text' => $message->content]],
            ];
        }

        $payload = ['contents' => $contents];

        if ($system !== []) {
            $payload['systemInstruction'] = ['parts' => [['text' => implode("\n\n", $system)]]];
        }

        $config = [];

        if ($request->temperature !== null) {
            $config['temperature'] = $request->temperature;
        }

        if ($request->maxTokens !== null) {
            $config['maxOutputTokens'] = $request->maxTokens;
        }

        // Native JSON mode: guarantees parseable JSON. The schema itself is
        // checked by StructuredGenerator.
        if ($request->jsonSchema !== null) {
            $config['responseMimeType'] = 'application/json';
        }

        // Only send generationConfig when it has keys: an empty PHP array
        // would be encoded as [] instead of {}.
        if ($config !== []) {
            $payload['generationConfig'] = $config;
        }

        return $payload;
    }

    /**
     * Join every text part, skipping the model's internal "thought" parts.
     *
     * @param  array<mixed>  $candidate
     */
    private function text(array $candidate): string
    {
        $parts = $candidate['content']['parts'] ?? [];
        $text = '';

        foreach (is_array($parts) ? $parts : [] as $part) {
            if (is_array($part) && is_string($part['text'] ?? null) && empty($part['thought'])) {
                $text .= $part['text'];
            }
        }

        return $text;
    }

    /**
     * Gemini bills "thinking" tokens as output, so count them as output.
     *
     * @param  array<mixed>  $data
     */
    private function usage(array $data): TokenUsage
    {
        $meta = is_array($data['usageMetadata'] ?? null) ? $data['usageMetadata'] : [];

        return new TokenUsage(
            (int) ($meta['promptTokenCount'] ?? 0),
            (int) ($meta['candidatesTokenCount'] ?? 0) + (int) ($meta['thoughtsTokenCount'] ?? 0),
        );
    }

    /**
     * @param  array<mixed>  $data
     */
    private function throwIfPromptBlocked(array $data): void
    {
        $reason = $data['promptFeedback']['blockReason'] ?? null;

        if (is_string($reason)) {
            throw new ContentFilteredException("[{$this->name}] blocked the prompt (blockReason: {$reason}).", $reason, $this->name);
        }
    }

    /**
     * Never return an empty string for a blocked or empty answer: a silent
     * empty response is the worst possible failure mode.
     *
     * @param  array<mixed>  $candidate
     */
    private function throwForEmptyCandidate(array $candidate, int $status): never
    {
        $reason = is_string($candidate['finishReason'] ?? null) ? $candidate['finishReason'] : 'UNKNOWN';

        if (in_array($reason, self::FILTERED_REASONS, true)) {
            throw new ContentFilteredException("[{$this->name}] blocked the answer (finishReason: {$reason}).", $reason, $this->name);
        }

        throw new ProviderException("[{$this->name}] returned an empty answer (finishReason: {$reason}).", $status, $this->name);
    }
}
