<?php

namespace BrainShahriar\LlmGateway\Listeners;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Events\LlmRequestCompleted;
use BrainShahriar\LlmGateway\Events\LlmRequestFailed;
use BrainShahriar\LlmGateway\Models\LlmLog;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Throwable;

/**
 * Writes one llm_logs row per call. Registered only when
 * config('llm.logging.enabled') is true.
 */
final class RecordLlmUsage
{
    public function __construct(
        private Repository $config,
        private ExceptionHandler $exceptions,
    ) {}

    public function handleCompleted(LlmRequestCompleted $event): void
    {
        $response = $event->response;

        $this->write($event->request, [
            'provider' => $response->provider,
            'model' => $response->model,
            'input_tokens' => $response->usage->inputTokens,
            'output_tokens' => $response->usage->outputTokens,
            'cost_usd' => $response->costUsd,
            'duration_ms' => (int) round($event->durationMs),
            'succeeded' => true,
            'response_body' => $this->config->get('llm.logging.store_responses') ? $response->content : null,
            'metadata' => $this->metadata($event->request, $response->metadata),
        ]);
    }

    public function handleFailed(LlmRequestFailed $event): void
    {
        $model = $event->request->model ?? $this->config->get("llm.providers.{$event->provider}.model");

        $this->write($event->request, [
            'provider' => $event->provider,
            'model' => is_string($model) && $model !== '' ? $model : 'unknown',
            'input_tokens' => 0,
            'output_tokens' => 0,
            'cost_usd' => null,
            'duration_ms' => (int) round($event->durationMs),
            'succeeded' => false,
            'error_class' => $event->exception::class,
            'error_message' => mb_substr($event->exception->getMessage(), 0, 2000),
            'metadata' => $this->metadata($event->request),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function write(LlmRequest $request, array $attributes): void
    {
        $promptKey = $request->metadata['prompt_key'] ?? null;
        $promptVersion = $request->metadata['prompt_version'] ?? null;

        $attributes += [
            'prompt_key' => is_string($promptKey) ? $promptKey : null,
            'prompt_version' => is_int($promptVersion) ? $promptVersion : null,
            // Off by default: prompts routinely contain customer PII.
            'prompt_body' => $this->config->get('llm.logging.store_prompts') ? $this->promptBody($request) : null,
        ];

        // Logging must never break the LLM call it describes: a missing
        // table or a database blip is reported, not thrown at the caller.
        try {
            LlmLog::query()->create($attributes);
        } catch (Throwable $e) {
            $this->exceptions->report($e);
        }
    }

    /**
     * @param  array<string, mixed>  $responseMetadata
     * @return array<string, mixed>|null
     */
    private function metadata(LlmRequest $request, array $responseMetadata = []): ?array
    {
        $metadata = array_merge($request->metadata, $responseMetadata);
        unset($metadata['prompt_key'], $metadata['prompt_version']);

        return $metadata === [] ? null : $metadata;
    }

    private function promptBody(LlmRequest $request): string
    {
        $parts = [];

        foreach ($request->messages as $message) {
            $parts[] = "[{$message->role}]\n{$message->content}";
        }

        return implode("\n\n", $parts);
    }
}
