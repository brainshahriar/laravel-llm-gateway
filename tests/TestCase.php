<?php

namespace BrainShahriar\LlmGateway\Tests;

use BrainShahriar\LlmGateway\Facades\Llm;
use BrainShahriar\LlmGateway\LlmGatewayServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Base class for every package test. Testbench boots a throwaway Laravel
 * application for each test, with our service provider loaded.
 */
abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        // No test may ever reach a real API: an un-faked request fails the test.
        Http::preventStrayRequests();

        // Retry delays are recorded instead of slept, so the suite stays fast.
        Sleep::fake();
    }

    /**
     * The service providers Testbench should load, as auto-discovery would
     * in a real app.
     *
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [LlmGatewayServiceProvider::class];
    }

    /**
     * @param  Application  $app
     * @return array<string, class-string>
     */
    protected function getPackageAliases($app): array
    {
        return ['Llm' => Llm::class];
    }

    /**
     * Configure the throwaway app before each test. Testbench has no
     * database by default, so use in-memory SQLite: fast, and nothing left
     * on disk.
     *
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        // Fake credentials: every HTTP call is faked, so these never leave the process.
        $app['config']->set('llm.providers.openai.key', 'test-openai-key');
        $app['config']->set('llm.providers.openai.model', 'gpt-test');
        $app['config']->set('llm.providers.gemini.key', 'test-gemini-key');
        $app['config']->set('llm.providers.gemini.model', 'gemini-test');

        // Logging tests turn this on; everything else needs no tables.
        $app['config']->set('llm.logging.enabled', false);
    }
}
