<?php

namespace BrainShahriar\LlmGateway\Tests\Dashboard;

use BrainShahriar\LlmGateway\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;

class DashboardPathTest extends TestCase
{
    use RefreshDatabase;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('llm.dashboard.enabled', true);
        $app['config']->set('llm.dashboard.path', 'admin/ai-usage');
    }

    #[Test]
    public function the_path_is_configurable(): void
    {
        Gate::define('viewLlmDashboard', fn ($user = null) => true);

        $this->get('/admin/ai-usage')->assertOk();
        $this->get('/llm')->assertNotFound();
    }
}
