<?php

namespace BrainShahriar\LlmGateway\Exceptions;

use Throwable;

/**
 * The provider could not be reached, or it answered with an error.
 *
 * $statusCode is the HTTP status, or null when no HTTP response was received
 * at all (connection refused, DNS failure, timeout).
 */
class ProviderException extends LlmException
{
    public function __construct(
        string $message,
        public readonly ?int $statusCode = null,
        public readonly ?string $provider = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
    }

    /**
     * Would sending the identical request again later plausibly succeed?
     * Yes for network failures, timeouts (408), rate limits (429) and server
     * errors (5xx). No for 400/401/403/404/422: the same request fails the
     * same way every time.
     */
    public function isRetryable(): bool
    {
        return $this->statusCode === null
            || $this->statusCode === 408
            || $this->statusCode === 429
            || $this->statusCode >= 500;
    }
}
