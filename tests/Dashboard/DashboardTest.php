<?php

namespace BrainShahriar\LlmGateway\Tests\Dashboard;

use BrainShahriar\LlmGateway\Models\LlmLog;
use BrainShahriar\LlmGateway\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('llm.dashboard.enabled', true);
    }

    private function seedLogs(): void
    {
        $base = ['duration_ms' => 400, 'succeeded' => true];

        LlmLog::query()->create($base + ['provider' => 'openai', 'model' => 'gpt-test', 'input_tokens' => 100, 'output_tokens' => 20, 'cost_usd' => 0.01]);
        LlmLog::query()->create($base + ['provider' => 'openai', 'model' => 'gpt-test', 'input_tokens' => 200, 'output_tokens' => 30, 'cost_usd' => 0.02]);
        LlmLog::query()->create(['provider' => 'gemini', 'model' => 'gemini-test', 'input_tokens' => 0, 'output_tokens' => 0, 'duration_ms' => 100, 'succeeded' => false, 'error_class' => 'App\\Boom']);

        // Older than 30 days: excluded from the totals.
        $old = LlmLog::query()->create($base + ['provider' => 'openai', 'model' => 'gpt-test', 'input_tokens' => 9999, 'output_tokens' => 9999, 'cost_usd' => 9.0]);
        $old->forceFill(['created_at' => Carbon::now()->subDays(45)])->save();
    }

    #[Test]
    public function it_is_forbidden_until_the_installer_defines_the_gate(): void
    {
        $this->get('/llm')->assertForbidden();
    }

    #[Test]
    public function it_is_forbidden_when_the_gate_says_no(): void
    {
        Gate::define('viewLlmDashboard', fn ($user = null) => false);

        $this->get('/llm')->assertForbidden();
    }

    #[Test]
    public function it_shows_the_last_30_days_when_the_gate_allows(): void
    {
        Gate::define('viewLlmDashboard', fn ($user = null) => true);
        $this->seedLogs();

        $this->get('/llm')
            ->assertOk()
            ->assertViewHas('totals', fn ($totals) => (int) $totals->requests === 3
                && (int) $totals->failed === 1
                && (int) $totals->input_tokens === 300
                && (int) $totals->output_tokens === 50
                && abs((float) $totals->cost_usd - 0.03) < 0.000001)
            ->assertViewHas('models', fn ($models) => $models->count() === 2 && $models->first()->model === 'gpt-test')
            ->assertViewHas('recent', fn ($recent) => $recent->count() === 4)
            ->assertSee('LLM Gateway')
            ->assertSee('gemini-test')
            ->assertSee('Boom');
    }

    #[Test]
    public function an_empty_dashboard_renders(): void
    {
        Gate::define('viewLlmDashboard', fn ($user = null) => true);

        $this->get('/llm')->assertOk()->assertSee('No requests logged yet.');
    }
}
