<?php

namespace BrainShahriar\LlmGateway\Tests\Reliability;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Data\Message;
use BrainShahriar\LlmGateway\Exceptions\ProviderException;
use BrainShahriar\LlmGateway\Exceptions\RateLimitException;
use BrainShahriar\LlmGateway\Providers\OpenAiProvider;
use BrainShahriar\LlmGateway\Providers\RetryingProvider;
use BrainShahriar\LlmGateway\Tests\Fixtures\Responses;
use BrainShahriar\LlmGateway\Tests\TestCase;
use Generator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\Test;

class RetryingProviderTest extends TestCase
{
    private function retrying(?LlmProvider $inner = null, int $times = 3): RetryingProvider
    {
        return new RetryingProvider(
            $inner ?? new OpenAiProvider(['key' => 'k', 'model' => 'gpt-test']),
            $times,
            baseDelayMs: 500,
            maxDelayMs: 8000,
            jitter: fn () => 1.0, // deterministic delays for the assertions
        );
    }

    private function request(): LlmRequest
    {
        return new LlmRequest([Message::user('Hi')]);
    }

    #[Test]
    public function two_429s_then_success_returns_the_result_after_three_calls(): void
    {
        Http::fake(['api.openai.com/*' => Http::sequence()
            ->push(Responses::error('slow down'), 429)
            ->push(Responses::error('slow down'), 429)
            ->push(Responses::openAi('finally'))]);

        $this->assertSame('finally', $this->retrying()->generate($this->request())->content);

        Http::assertSentCount(3);
    }

    #[Test]
    public function the_sleeps_grow_exponentially(): void
    {
        Http::fake(['api.openai.com/*' => Http::sequence()
            ->push(Responses::error('down'), 503)
            ->push(Responses::error('down'), 503)
            ->push(Responses::error('down'), 503)
            ->push(Responses::openAi('ok'))]);

        $this->retrying(times: 4)->generate($this->request());

        Sleep::assertSequence([
            Sleep::for(500)->milliseconds(),
            Sleep::for(1000)->milliseconds(),
            Sleep::for(2000)->milliseconds(),
        ]);
    }

    #[Test]
    public function jitter_keeps_each_delay_between_half_and_all_of_the_backoff(): void
    {
        $retrying = new RetryingProvider(new OpenAiProvider(['key' => 'k', 'model' => 'm']), 3, 500, 8000);
        $error = new ProviderException('down', 503);

        for ($i = 0; $i < 50; $i++) {
            $delay = $retrying->delayMs($error, 3); // backoff for attempt 3 is 2000ms

            $this->assertGreaterThanOrEqual(1000, $delay);
            $this->assertLessThanOrEqual(2000, $delay);
        }
    }

    #[Test]
    public function a_401_is_not_retried(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(Responses::error('Incorrect API key'), 401)]);

        try {
            $this->retrying()->generate($this->request());
            $this->fail('Expected ProviderException.');
        } catch (ProviderException $e) {
            $this->assertSame(401, $e->statusCode);
        }

        Http::assertSentCount(1);
        Sleep::assertNeverSlept();
    }

    #[Test]
    public function the_last_error_is_rethrown_when_attempts_run_out(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(Responses::error('still down'), 500)]);

        try {
            $this->retrying()->generate($this->request());
            $this->fail('Expected ProviderException.');
        } catch (ProviderException $e) {
            $this->assertSame(500, $e->statusCode);
        }

        Http::assertSentCount(3);
    }

    #[Test]
    public function retry_after_is_honoured(): void
    {
        Http::fake(['api.openai.com/*' => Http::sequence()
            ->push(Responses::error('wait'), 429, ['Retry-After' => '2'])
            ->push(Responses::openAi('ok'))]);

        $this->retrying()->generate($this->request());

        Sleep::assertSequence([Sleep::for(2000)->milliseconds()]);
    }

    #[Test]
    public function a_retry_after_longer_than_the_max_delay_is_thrown_at_once(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(Responses::error('wait'), 429, ['Retry-After' => '60'])]);

        $this->expectException(RateLimitException::class);

        try {
            $this->retrying()->generate($this->request());
        } finally {
            Http::assertSentCount(1);
            Sleep::assertNeverSlept();
        }
    }

    #[Test]
    public function connection_failures_are_retried(): void
    {
        Http::fake(['api.openai.com/*' => Http::sequence()
            ->pushFailedConnection()
            ->push(Responses::openAi('ok'))]);

        $this->assertSame('ok', $this->retrying()->generate($this->request())->content);
    }

    #[Test]
    public function a_stream_is_retried_if_it_fails_before_the_first_chunk(): void
    {
        Http::fake(['api.openai.com/*' => Http::sequence()
            ->push(Responses::error('down'), 503)
            ->push(Responses::openAiStream(['Hel', 'lo']))]);

        $this->assertSame(['Hel', 'lo'], iterator_to_array($this->retrying()->stream($this->request()), false));
    }

    #[Test]
    public function a_stream_is_not_retried_after_a_chunk_was_yielded(): void
    {
        $inner = new class implements LlmProvider
        {
            public int $calls = 0;

            public function name(): string
            {
                return 'flaky';
            }

            public function generate(LlmRequest $request): LlmResponse
            {
                throw new \LogicException('not used');
            }

            public function stream(LlmRequest $request): Generator
            {
                $this->calls++;

                yield 'partial ';

                throw new ProviderException('connection dropped', 503);
            }
        };

        $chunks = [];

        try {
            foreach ($this->retrying($inner)->stream($this->request()) as $chunk) {
                $chunks[] = $chunk;
            }
            $this->fail('Expected ProviderException.');
        } catch (ProviderException) {
            // expected
        }

        $this->assertSame(['partial '], $chunks);
        $this->assertSame(1, $inner->calls);
    }
}
