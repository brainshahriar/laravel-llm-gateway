<?php

namespace BrainShahriar\LlmGateway\Facades;

use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\LlmManager;
use BrainShahriar\LlmGateway\Testing\FakeLlmManager;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use Throwable;

/**
 * @method static \BrainShahriar\LlmGateway\PendingLlmRequest prompt(string $key)
 * @method static \BrainShahriar\LlmGateway\PendingLlmRequest raw(string $text)
 * @method static \BrainShahriar\LlmGateway\Data\LlmResponse generate(\BrainShahriar\LlmGateway\Data\LlmRequest $request)
 * @method static \Generator<int, string, mixed, \BrainShahriar\LlmGateway\Data\LlmResponse|null> stream(\BrainShahriar\LlmGateway\Data\LlmRequest $request)
 * @method static \BrainShahriar\LlmGateway\Contracts\LlmProvider driver(string|null $driver = null)
 * @method static \BrainShahriar\LlmGateway\LlmManager extend(string $driver, \Closure $callback)
 * @method static string getDefaultDriver()
 * @method static list<string> configuredProviders()
 * @method static \BrainShahriar\LlmGateway\Support\CircuitBreaker circuitBreaker(string $provider)
 * @method static \BrainShahriar\LlmGateway\LlmManager forgetDrivers()
 * @method static \BrainShahriar\LlmGateway\Testing\FakeLlmManager push(string|\BrainShahriar\LlmGateway\Data\LlmResponse|\Throwable ...$responses)
 * @method static list<\BrainShahriar\LlmGateway\Data\LlmRequest> recorded()
 * @method static void assertSent(callable $callback)
 * @method static void assertSentTimes(int $times)
 * @method static void assertNothingSent()
 * @method static void assertSentContaining(string $needle)
 * @method static void assertPromptUsed(string $key)
 *
 * @see LlmManager
 * @see FakeLlmManager
 */
class Llm extends Facade
{
    /**
     * Replace the real gateway with a fake, like Mail::fake() or Http::fake().
     *
     * @param  array<int, string|LlmResponse|Throwable>  $responses  answered in order
     */
    public static function fake(array $responses = []): FakeLlmManager
    {
        $fake = new FakeLlmManager($responses, static::getFacadeApplication() ?? Container::getInstance());

        static::swap($fake);

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return LlmManager::class;
    }
}
