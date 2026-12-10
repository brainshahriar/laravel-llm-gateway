<?php

namespace BrainShahriar\LlmGateway\Tests\Contracts;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Data\Message;
use BrainShahriar\LlmGateway\Exceptions\ProviderException;
use BrainShahriar\LlmGateway\Exceptions\RateLimitException;
use BrainShahriar\LlmGateway\Tests\Fixtures\Responses;
use BrainShahriar\LlmGateway\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;

/**
 * Behaviour EVERY driver must have. Each driver's test extends this, so a
 * third driver cannot quietly drift (for example, by reporting 0 tokens
 * because nobody checked).
 */
abstract class ProviderContractTestCase extends TestCase
{
    abstract protected function provider(): LlmProvider;

    abstract protected function expectedName(): string;

    /** URL pattern for Http::fake(). */
    abstract protected function endpoint(): string;

    /**
     * A successful body with this content, 12 input and 5 output tokens.
     *
     * @return array<string, mixed>
     */
    abstract protected function successBody(string $content): array;

    /**
     * A streamed body yielding these chunks.
     *
     * @param  list<string>  $chunks
     */
    abstract protected function streamBody(array $chunks): string;

    protected function request(): LlmRequest
    {
        return new LlmRequest([Message::user('Say hello.')]);
    }

    #[Test]
    public function it_returns_its_provider_name(): void
    {
        $this->assertSame($this->expectedName(), $this->provider()->name());
    }

    #[Test]
    public function it_populates_content_provider_model_and_usage(): void
    {
        Http::fake([$this->endpoint() => Http::response($this->successBody('Hello there!'))]);

        $response = $this->provider()->generate($this->request());

        $this->assertSame('Hello there!', $response->content);
        $this->assertSame($this->expectedName(), $response->provider);
        $this->assertNotSame('', $response->model);
        $this->assertSame(12, $response->usage->inputTokens);
        $this->assertSame(5, $response->usage->outputTokens);
        $this->assertNotEmpty($response->raw);
    }

    #[Test]
    public function it_throws_a_rate_limit_exception_on_429(): void
    {
        Http::fake([$this->endpoint() => Http::response(Responses::error('Slow down'), 429, ['Retry-After' => '7'])]);

        try {
            $this->provider()->generate($this->request());
            $this->fail('Expected a RateLimitException.');
        } catch (RateLimitException $e) {
            $this->assertSame(429, $e->statusCode);
            $this->assertSame(7, $e->retryAfterSeconds);
            $this->assertStringContainsString('Slow down', $e->getMessage());
        }
    }

    #[Test]
    public function it_throws_a_provider_exception_with_the_status_and_message_on_500(): void
    {
        Http::fake([$this->endpoint() => Http::response(Responses::error('Upstream exploded'), 500)]);

        try {
            $this->provider()->generate($this->request());
            $this->fail('Expected a ProviderException.');
        } catch (ProviderException $e) {
            $this->assertNotInstanceOf(RateLimitException::class, $e);
            $this->assertSame(500, $e->statusCode);
            $this->assertStringContainsString('Upstream exploded', $e->getMessage());
        }
    }

    #[Test]
    public function it_turns_a_connection_failure_into_a_retryable_provider_exception(): void
    {
        Http::fake([$this->endpoint() => Http::failedConnection('Connection refused')]);

        try {
            $this->provider()->generate($this->request());
            $this->fail('Expected a ProviderException.');
        } catch (ProviderException $e) {
            $this->assertNull($e->statusCode);
            $this->assertTrue($e->isRetryable());
        }
    }

    #[Test]
    public function it_streams_chunks_and_returns_the_full_response(): void
    {
        Http::fake([$this->endpoint() => Http::response($this->streamBody(['Hel', 'lo', ' world']))]);

        $stream = $this->provider()->stream($this->request());
        $chunks = iterator_to_array($stream, false);
        $final = $stream->getReturn();

        $this->assertSame(['Hel', 'lo', ' world'], $chunks);
        $this->assertInstanceOf(LlmResponse::class, $final);
        $this->assertSame('Hello world', $final->content);
        $this->assertGreaterThan(0, $final->usage->total());
    }
}
