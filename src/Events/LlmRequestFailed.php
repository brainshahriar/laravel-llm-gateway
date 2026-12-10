<?php

namespace BrainShahriar\LlmGateway\Events;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use Throwable;

/**
 * One call failed, after its retries and any fallback.
 */
final class LlmRequestFailed
{
    public function __construct(
        public readonly LlmRequest $request,
        public readonly Throwable $exception,
        public readonly string $provider,
        public readonly float $durationMs = 0.0,
    ) {}
}
