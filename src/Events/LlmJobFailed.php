<?php

namespace BrainShahriar\LlmGateway\Events;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use Throwable;

/**
 * A queued GenerateLlmResponse job gave up for good: its retry deadline
 * passed, or the error was permanent.
 *
 * Separate from LlmRequestFailed on purpose. That event fires for every
 * failed call (and writes a log row); this one fires once per job, when
 * there is nothing left to try - the moment to alert someone.
 */
final class LlmJobFailed
{
    public function __construct(
        public readonly LlmRequest $request,
        public readonly Throwable $exception,
        public readonly ?string $provider,
    ) {}
}
