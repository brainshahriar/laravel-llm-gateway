<?php

namespace BrainShahriar\LlmGateway\Events;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;

/**
 * $response->provider and $response->model name who actually answered,
 * which after a fallback is not the provider that was asked.
 */
final class LlmRequestCompleted
{
    public function __construct(
        public readonly LlmRequest $request,
        public readonly LlmResponse $response,
        public readonly float $durationMs,
    ) {}
}
