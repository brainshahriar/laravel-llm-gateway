<?php

namespace BrainShahriar\LlmGateway\Exceptions;

/**
 * The provider answered successfully (HTTP 200) but returned no content,
 * because a safety filter blocked the prompt or the answer.
 *
 * Not retried (the same prompt is blocked again), not counted by the circuit
 * breaker (the service is healthy) and never sent to a fallback provider
 * (routing around a safety filter is not a decision to make automatically).
 */
class ContentFilteredException extends ProviderException
{
    public function __construct(
        string $message,
        public readonly ?string $reason = null,
        ?string $provider = null,
    ) {
        parent::__construct($message, 200, $provider);
    }
}
