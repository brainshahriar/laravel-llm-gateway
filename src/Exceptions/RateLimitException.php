<?php

namespace BrainShahriar\LlmGateway\Exceptions;

use Throwable;

/**
 * The provider answered 429 Too Many Requests.
 */
class RateLimitException extends ProviderException
{
    public function __construct(
        string $message,
        public readonly ?int $retryAfterSeconds = null,
        ?string $provider = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 429, $provider, $previous);
    }
}
