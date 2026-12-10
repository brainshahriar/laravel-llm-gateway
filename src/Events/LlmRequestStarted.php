<?php

namespace BrainShahriar\LlmGateway\Events;

use BrainShahriar\LlmGateway\Data\LlmRequest;

final class LlmRequestStarted
{
    public function __construct(
        public readonly LlmRequest $request,
        public readonly string $provider,
    ) {}
}
