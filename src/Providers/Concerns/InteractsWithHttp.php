<?php

namespace BrainShahriar\LlmGateway\Providers\Concerns;

use BrainShahriar\LlmGateway\Exceptions\InvalidConfigurationException;
use BrainShahriar\LlmGateway\Exceptions\ProviderException;
use BrainShahriar\LlmGateway\Exceptions\RateLimitException;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

/**
 * Turns HTTP-level failures into this package's exception types, the same
 * way for every driver.
 */
trait InteractsWithHttp
{
    abstract public function name(): string;

    /**
     * Read a required string value from the provider's config block.
     *
     * @param  array<string, mixed>  $config
     */
    protected static function requireString(array $config, string $key, string $name, string $hint): string
    {
        $value = $config[$key] ?? null;

        if (! is_string($value) || $value === '') {
            throw new InvalidConfigurationException(
                "Provider [{$name}] has no '{$key}' configured. {$hint}"
            );
        }

        return $value;
    }

    /**
     * Send a request, converting network failures (no HTTP response at all)
     * into a ProviderException with a null status code.
     *
     * @param  Closure(): Response  $send
     */
    protected function send(Closure $send): Response
    {
        try {
            return $send();
        } catch (ConnectionException $e) {
            throw new ProviderException(
                "[{$this->name()}] could not connect: {$e->getMessage()}",
                null,
                $this->name(),
                $e,
            );
        }
    }

    protected function throwIfFailed(Response $response): void
    {
        if ($response->status() === 429) {
            throw new RateLimitException(
                "[{$this->name()}] rate limit exceeded: {$this->errorMessage($response)}",
                $this->retryAfterSeconds($response),
                $this->name(),
            );
        }

        if ($response->failed()) {
            throw new ProviderException(
                "[{$this->name()}] request failed with HTTP {$response->status()}: {$this->errorMessage($response)}",
                $response->status(),
                $this->name(),
            );
        }
    }

    /**
     * The provider's own error message, which is far more useful than the
     * status code alone (e.g. "Incorrect API key provided").
     */
    protected function errorMessage(Response $response): string
    {
        $message = $response->json('error.message');

        if (is_string($message) && $message !== '') {
            return $message;
        }

        return mb_substr(trim($response->body()), 0, 500) ?: 'no error message in the response body';
    }

    /**
     * Retry-After may be a number of seconds or an HTTP date.
     */
    protected function retryAfterSeconds(Response $response): ?int
    {
        $header = trim($response->header('Retry-After'));

        if ($header === '') {
            return null;
        }

        if (ctype_digit($header)) {
            return (int) $header;
        }

        $timestamp = strtotime($header);

        return $timestamp === false ? null : max(0, $timestamp - time());
    }
}
