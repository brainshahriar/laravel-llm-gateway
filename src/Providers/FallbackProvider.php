<?php

namespace BrainShahriar\LlmGateway\Providers;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Exceptions\CircuitOpenException;
use BrainShahriar\LlmGateway\Exceptions\ContentFilteredException;
use BrainShahriar\LlmGateway\Exceptions\LlmException;
use BrainShahriar\LlmGateway\Exceptions\ProviderException;
use Generator;
use Throwable;

/**
 * Decorator: when the primary provider is down, ask the fallback provider
 * exactly once. Your app degrades to a second vendor instead of failing.
 *
 * The fallback is never itself wrapped in a FallbackProvider, so this can
 * never recurse.
 */
final class FallbackProvider implements LlmProvider
{
    public function __construct(
        private LlmProvider $primary,
        private LlmProvider $fallback,
    ) {}

    public function name(): string
    {
        return $this->primary->name();
    }

    public function generate(LlmRequest $request): LlmResponse
    {
        try {
            return $this->primary->generate($request);
        } catch (LlmException $e) {
            if (! self::shouldFallBack($e)) {
                throw $e;
            }

            // The response carries the FALLBACK's provider and model names
            // (set by its driver), so costs are attributed to the right vendor.
            return $this->fallback->generate($this->forFallback($request))
                ->withMetadata($this->metadata($e));
        }
    }

    /**
     * Fall back only if the primary fails before its first chunk; after
     * that, chunks may already be on the user's screen.
     */
    public function stream(LlmRequest $request): Generator
    {
        $stream = $this->primary->stream($request);

        try {
            $stream->current();
        } catch (LlmException $e) {
            if (! self::shouldFallBack($e)) {
                throw $e;
            }

            $response = yield from $this->fallback->stream($this->forFallback($request));

            return $response?->withMetadata($this->metadata($e));
        }

        if (! $stream->valid()) {
            return $stream->getReturn();
        }

        return yield from $stream;
    }

    /**
     * Fall back when the primary is down or unusable: an open circuit, a
     * network failure, 5xx, 429 after retries, or 401/403 (a bad key for
     * THIS vendor says nothing about the other one).
     *
     * Do NOT fall back on 400/422 (the request itself is invalid and will be
     * invalid anywhere), on content filtering (routing around a safety
     * filter is not a decision to make automatically), or on schema
     * validation failures (the model answered; it was just wrong).
     */
    public static function shouldFallBack(Throwable $e): bool
    {
        if ($e instanceof CircuitOpenException) {
            return true;
        }

        if ($e instanceof ContentFilteredException) {
            return false;
        }

        if ($e instanceof ProviderException) {
            return ! in_array($e->statusCode, [400, 422], true);
        }

        return false;
    }

    /**
     * A model name belongs to one vendor ('gpt-...' means nothing to Gemini),
     * so the fallback uses its own configured model.
     */
    private function forFallback(LlmRequest $request): LlmRequest
    {
        return $request->withModel(null);
    }

    /**
     * @return array<string, mixed>
     */
    private function metadata(LlmException $e): array
    {
        return [
            'fell_back_from' => $this->primary->name(),
            'fallback_reason' => $e->getMessage(),
        ];
    }
}
