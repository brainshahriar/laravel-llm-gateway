<?php

namespace BrainShahriar\LlmGateway\Tests;

use BrainShahriar\LlmGateway\LlmGatewayServiceProvider;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use PHPUnit\Framework\Attributes\Test;

class ServiceProviderTest extends TestCase
{
    #[Test]
    public function it_merges_the_package_config_defaults(): void
    {
        $this->assertSame('openai', config('llm.default'));
        $this->assertFalse(config('llm.logging.store_prompts'));
        $this->assertFalse(config('llm.dashboard.enabled'));
        $this->assertSame('llm_', config('llm.table_prefix'));
    }

    #[Test]
    public function the_dashboard_gate_denies_everyone_by_default(): void
    {
        $this->assertFalse(Gate::check('viewLlmDashboard'));
    }

    #[Test]
    public function the_config_and_views_are_publishable(): void
    {
        $this->assertArrayHasKey(LlmGatewayServiceProvider::class, ServiceProvider::$publishes);
        $this->assertNotEmpty(ServiceProvider::pathsToPublish(LlmGatewayServiceProvider::class, 'llm-config'));
        $this->assertNotEmpty(ServiceProvider::pathsToPublish(LlmGatewayServiceProvider::class, 'llm-views'));
    }

    #[Test]
    public function the_artisan_commands_are_registered(): void
    {
        $commands = array_keys(Artisan::all());

        $this->assertContains('llm:prompt:create', $commands);
        $this->assertContains('llm:prompt:activate', $commands);
        $this->assertContains('llm:circuit', $commands);
    }
}
