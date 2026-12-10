<?php

namespace BrainShahriar\LlmGateway\Providers;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Exceptions\ProviderException;
use BrainShahriar\LlmGateway\Exceptions\RateLimitException;
use Closure;
use Generator;
use Illuminate\Support\Sleep;

/**
 * Decorator: retries temporary failures with exponential backoff and jitter.
 *
 * Written once here, it works for every driver, present and future - which
 * is why drivers themselves never retry.
 */
final class RetryingProvider implements LlmProvider
{
    /** @var Closure(): float */
    private Closure $jitter;

    /**
     * @param  int  $times  maximum attempts per call, including the first
     * @param  (Closure(): float)|null  $jitter  returns a factor in [0.5, 1.0]; injectable for tests
     */
    public function __construct(
        private LlmProvider $inner,
        private int $times,
        private int $baseDelayMs,
        private int $maxDelayMs,
        ?Closure $jitter = null,
    ) {
        $this->jitter = $jitter ?? static fn (): float => 0.5 + (mt_rand() / mt_getrandmax()) * 0.5;
    }

    public function name(): string
    {
        return $this->inner->name();
    }

    public function generate(LlmRequest $request): LlmResponse
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->inner->generate($request);
            } catch (ProviderException $e) {
                $this->waitOrRethrow($e, $attempt);
            }
        }
    }

    /**
     * Retry only if the failure happens BEFORE the first chunk. Once a chunk
     * has been yielded it may already be on the user's screen, and a retry
     * would send those tokens a second time.
     */
    public function stream(LlmRequest $request): Generator
    {
        for ($attempt = 1; ; $attempt++) {
            $stream = $this->inner->stream($request);

            try {
                // Runs the inner generator up to its first chunk: this is
                // where the HTTP request is sent and can fail.
                $stream->current();

                break;
            } catch (ProviderException $e) {
                $this->waitOrRethrow($e, $attempt);
            }
        }

        if (! $stream->valid()) {
            return $stream->getReturn();
        }

        return yield from $stream;
    }

    /**
     * The delay before the next attempt, or null to give up now.
     */
    public function delayMs(ProviderException $e, int $attempt): ?int
    {
        // The provider knows better than our formula when to come back.
        if ($e instanceof RateLimitException && $e->retryAfterSeconds !== null) {
            $delay = $e->retryAfterSeconds * 1000;

            // But never block longer than max_delay_ms: a web request must
            // not hang for a minute. Give up now and let the caller (or a
            // queued job's own retry) decide.
            return $delay <= $this->maxDelayMs ? $delay : null;
        }

        $delay = min($this->maxDelayMs, $this->baseDelayMs * 2 ** ($attempt - 1));

        // Jitter: without it, every client that was rate limited at the same
        // moment retries at the same moment, and gets rate limited again.
        return (int) round($delay * ($this->jitter)());
    }

    private function waitOrRethrow(ProviderException $e, int $attempt): void
    {
        // 400/401/403/404/422 fail identically every time: rethrow at once.
        if (! $e->isRetryable() || $attempt >= $this->times) {
            throw $e;
        }

        $delay = $this->delayMs($e, $attempt);

        if ($delay === null) {
            throw $e;
        }

        // Sleep (not usleep) so tests can use Sleep::fake() and run instantly.
        Sleep::for($delay)->milliseconds();
    }
}
