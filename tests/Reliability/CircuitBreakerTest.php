<?php

namespace BrainShahriar\LlmGateway\Tests\Reliability;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\Message;
use BrainShahriar\LlmGateway\Exceptions\CircuitOpenException;
use BrainShahriar\LlmGateway\Exceptions\ContentFilteredException;
use BrainShahriar\LlmGateway\Exceptions\ProviderException;
use BrainShahriar\LlmGateway\Exceptions\SchemaValidationException;
use BrainShahriar\LlmGateway\LlmManager;
use BrainShahriar\LlmGateway\Providers\CircuitBreakerProvider;
use BrainShahriar\LlmGateway\Support\CircuitBreaker;
use BrainShahriar\LlmGateway\Tests\Fixtures\Responses;
use BrainShahriar\LlmGateway\Tests\Fixtures\ScriptedProvider;
use BrainShahriar\LlmGateway\Tests\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Throwable;

class CircuitBreakerTest extends TestCase
{
    private function breaker(): CircuitBreaker
    {
        return new CircuitBreaker(Cache::store('array'), 'openai', failureThreshold: 3, cooldownSeconds: 60);
    }

    /**
     * @param  list<string|Throwable>  $script
     */
    private function provider(array $script, ?CircuitBreaker $breaker = null): array
    {
        $inner = new ScriptedProvider('openai', $script);

        return [$inner, new CircuitBreakerProvider($inner, $breaker ?? $this->breaker())];
    }

    private function request(): LlmRequest
    {
        return new LlmRequest([Message::user('Hi')]);
    }

    private function callIgnoringErrors(CircuitBreakerProvider $provider, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            try {
                $provider->generate($this->request());
            } catch (Throwable) {
                // counted by the breaker
            }
        }
    }

    #[Test]
    public function the_circuit_opens_after_n_failures(): void
    {
        $down = new ProviderException('down', 503);
        [, $provider] = $this->provider([$down, $down, $down]);

        $this->callIgnoringErrors($provider, 2);
        $this->assertSame(CircuitBreaker::CLOSED, $this->breaker()->state());

        $this->callIgnoringErrors($provider, 1);
        $this->assertSame(CircuitBreaker::OPEN, $this->breaker()->state());
    }

    #[Test]
    public function an_open_circuit_fails_fast_without_calling_the_provider(): void
    {
        $down = new ProviderException('down', 503);
        [$inner, $provider] = $this->provider([$down, $down, $down]);
        $this->callIgnoringErrors($provider, 3);

        try {
            $provider->generate($this->request());
            $this->fail('Expected CircuitOpenException.');
        } catch (CircuitOpenException $e) {
            $this->assertSame('openai', $e->provider);
            $this->assertSame(60, $e->secondsRemaining);
            $this->assertStringContainsString('in 60 second(s)', $e->getMessage());
        }

        $this->assertSame(3, $inner->calls);
    }

    #[Test]
    public function an_open_circuit_sends_no_http_request(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(Responses::error('down'), 500)]);
        config(['llm.retry.times' => 1, 'llm.circuit_breaker.failures' => 2]);
        $provider = $this->app->make(LlmManager::class)->driver('openai');

        for ($i = 0; $i < 4; $i++) {
            try {
                $provider->generate($this->request());
            } catch (Throwable) {
                //
            }
        }

        Http::assertSentCount(2);
    }

    #[Test]
    public function after_the_cooldown_one_trial_request_is_allowed_and_success_closes_the_circuit(): void
    {
        $down = new ProviderException('down', 503);
        [$inner, $provider] = $this->provider([$down, $down, $down, 'recovered']);
        $this->callIgnoringErrors($provider, 3);

        $this->travel(61)->seconds();
        $this->assertSame(CircuitBreaker::HALF_OPEN, $this->breaker()->state());

        $this->assertSame('recovered', $provider->generate($this->request())->content);
        $this->assertSame(CircuitBreaker::CLOSED, $this->breaker()->state());
        $this->assertSame(4, $inner->calls);
    }

    #[Test]
    public function while_a_trial_request_is_running_other_calls_still_fail_fast(): void
    {
        $breaker = $this->breaker();
        $down = new ProviderException('down', 503);
        [, $provider] = $this->provider([$down, $down, $down], $breaker);
        $this->callIgnoringErrors($provider, 3);
        $this->travel(61)->seconds();

        $this->assertTrue($breaker->beforeCall()); // this worker wins the trial

        $this->expectException(CircuitOpenException::class);
        $this->expectExceptionMessage('A trial request is already in progress.');

        $breaker->beforeCall(); // another worker
    }

    #[Test]
    public function a_failed_trial_request_reopens_the_circuit_for_a_full_cooldown(): void
    {
        $down = new ProviderException('down', 503);
        [, $provider] = $this->provider([$down, $down, $down, $down]);
        $this->callIgnoringErrors($provider, 3);
        $this->travel(61)->seconds();

        $this->callIgnoringErrors($provider, 1);

        $this->assertSame(CircuitBreaker::OPEN, $this->breaker()->state());
        $this->assertSame(60, $this->breaker()->secondsRemaining());
    }

    #[Test]
    public function client_errors_content_filters_and_schema_failures_do_not_count(): void
    {
        [, $provider] = $this->provider([
            new ProviderException('bad request', 400),
            new ProviderException('unprocessable', 422),
            new ContentFilteredException('blocked', 'SAFETY'),
            new SchemaValidationException('wrong shape', '{}'),
            new ProviderException('bad request', 400),
        ]);

        $this->callIgnoringErrors($provider, 5);

        $this->assertSame(CircuitBreaker::CLOSED, $this->breaker()->state());
        $this->assertSame(0, $this->breaker()->failures());
    }

    #[Test]
    public function a_success_resets_the_failure_count(): void
    {
        $down = new ProviderException('down', 503);
        [, $provider] = $this->provider([$down, $down, 'ok', $down, $down]);

        $this->callIgnoringErrors($provider, 5);

        $this->assertSame(CircuitBreaker::CLOSED, $this->breaker()->state());
        $this->assertSame(2, $this->breaker()->failures());
    }

    #[Test]
    public function the_circuit_command_shows_and_resets_the_state(): void
    {
        config(['llm.circuit_breaker.store' => 'array']);
        $breaker = $this->app->make(LlmManager::class)->circuitBreaker('openai');
        for ($i = 0; $i < 5; $i++) {
            $breaker->recordFailure(false);
        }

        $this->artisan('llm:circuit', ['provider' => 'openai'])
            ->expectsTable(['Provider', 'State', 'Recent failures', 'Seconds until trial request'], [['openai', 'open', 0, 60]])
            ->assertSuccessful();

        $this->artisan('llm:circuit', ['provider' => 'openai', '--reset' => true])
            ->expectsOutputToContain('reset: closed')
            ->assertSuccessful();

        $this->assertSame(CircuitBreaker::CLOSED, $breaker->state());
    }
}
