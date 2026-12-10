<?php

namespace BrainShahriar\LlmGateway\Tests;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\Message;
use BrainShahriar\LlmGateway\Exceptions\LlmException;
use BrainShahriar\LlmGateway\Facades\Llm;
use BrainShahriar\LlmGateway\LlmManager;
use BrainShahriar\LlmGateway\Providers\ObservableProvider;
use BrainShahriar\LlmGateway\Tests\Fixtures\Responses;
use BrainShahriar\LlmGateway\Tests\Fixtures\ScriptedProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;

class LlmManagerTest extends TestCase
{
    private function request(): LlmRequest
    {
        return new LlmRequest([Message::user('Hi')]);
    }

    #[Test]
    public function the_default_driver_is_openai_and_calls_openai(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(Responses::openAi('from openai'))]);

        $provider = $this->app->make(LlmManager::class)->driver();

        $this->assertSame('openai', $provider->name());
        $this->assertSame('from openai', $provider->generate($this->request())->content);
    }

    #[Test]
    public function every_driver_comes_wrapped_in_the_decorators(): void
    {
        $this->assertInstanceOf(ObservableProvider::class, $this->app->make(LlmManager::class)->driver('gemini'));
    }

    #[Test]
    public function the_manager_is_a_singleton_and_caches_drivers(): void
    {
        $manager = $this->app->make(LlmManager::class);

        $this->assertSame($manager, $this->app->make(LlmManager::class));
        $this->assertSame($manager->driver('openai'), $manager->driver('openai'));
    }

    #[Test]
    public function an_unknown_provider_gets_a_helpful_error_listing_the_configured_ones(): void
    {
        $this->expectException(LlmException::class);
        $this->expectExceptionMessage('LLM provider [anthropicc] is not configured. Configured providers: openai, gemini.');

        $this->app->make(LlmManager::class)->driver('anthropicc');
    }

    #[Test]
    public function an_unknown_driver_type_is_explained(): void
    {
        config(['llm.providers.weird' => ['driver' => 'carrier-pigeon']]);

        $this->expectException(LlmException::class);
        $this->expectExceptionMessage('uses driver [carrier-pigeon], which does not exist');

        $this->app->make(LlmManager::class)->driver('weird');
    }

    #[Test]
    public function installers_can_register_their_own_driver_with_extend(): void
    {
        Llm::extend('internal', fn ($app, array $config, string $name) => new ScriptedProvider($name, ['from internal']));

        $this->assertSame('from internal', Llm::driver('internal')->generate($this->request())->content);
        $this->assertContains('internal', Llm::configuredProviders());
    }

    #[Test]
    public function a_configured_provider_can_reuse_the_openai_driver_for_a_compatible_api(): void
    {
        config(['llm.providers.local' => [
            'driver' => 'openai',
            'key' => 'local-key',
            'base_url' => 'http://localhost:11434/v1',
            'model' => 'local-model',
        ]]);
        Http::fake(['localhost:11434/*' => Http::response(Responses::openAi('from local'))]);

        $response = Llm::driver('local')->generate($this->request());

        $this->assertSame('local', $response->provider);
        Http::assertSent(fn (Request $request) => $request->url() === 'http://localhost:11434/v1/chat/completions');
    }

    #[Test]
    public function the_facade_passes_generate_through_to_the_default_driver(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(Responses::openAi('via facade'))]);

        $this->assertSame('via facade', Llm::generate($this->request())->content);
    }
}
