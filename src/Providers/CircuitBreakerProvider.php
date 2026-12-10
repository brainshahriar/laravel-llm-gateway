<?php

namespace BrainShahriar\LlmGateway\Providers;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Exceptions\ContentFilteredException;
use BrainShahriar\LlmGateway\Exceptions\ProviderException;
use BrainShahriar\LlmGateway\Support\CircuitBreaker;
use Generator;
use Throwable;

/**
 * Decorator: stops calling a provider that keeps failing.
 *
 * Retries help with a blip but make a sustained outage worse: every request
 * takes three times as long to fail while hammering a service that is down.
 * Once the circuit opens, calls fail instantly with CircuitOpenException
 * (and FallbackProvider can switch to the second provider).
 */
final class CircuitBreakerProvider implements LlmProvider
{
    public function __construct(
        private LlmProvider $inner,
        private CircuitBreaker $breaker,
    ) {}

    public function name(): string
    {
        return $this->inner->name();
    }

    public function generate(LlmRequest $request): LlmResponse
    {
        $isTrial = $this->breaker->beforeCall();

        try {
            $response = $this->inner->generate($request);
        } catch (Throwable $e) {
            $this->recordFailure($e, $isTrial);

            throw $e;
        }

        $this->breaker->recordSuccess();

        return $response;
    }

    public function stream(LlmRequest $request): Generator
    {
        $isTrial = $this->breaker->beforeCall();

        try {
            $response = yield from $this->inner->stream($request);
        } catch (Throwable $e) {
            $this->recordFailure($e, $isTrial);

            throw $e;
        }

        $this->breaker->recordSuccess();

        return $response;
    }

    /**
     * Does this failure say the SERVICE is unhealthy?
     *
     * Yes: network errors, timeouts, 429, 5xx (all of which have already
     * survived every retry by the time they reach us), and 401/403 (this
     * provider is unusable with our credentials).
     *
     * No: 400/404/422 (our request was wrong, the service is fine), content
     * filtering, and SchemaValidationException - that is the model being
     * unhelpful, not the service being down. It is not a ProviderException,
     * so it is never counted here.
     */
    public static function countsAsFailure(Throwable $e): bool
    {
        if (! $e instanceof ProviderException || $e instanceof ContentFilteredException) {
            return false;
        }

        return $e->isRetryable() || in_array($e->statusCode, [401, 403], true);
    }

    private function recordFailure(Throwable $e, bool $isTrial): void
    {
        if (self::countsAsFailure($e)) {
            $this->breaker->recordFailure($isTrial);
        } elseif ($isTrial) {
            $this->breaker->releaseTrial();
        }
    }
}
