<?php

namespace BrainShahriar\LlmGateway;

use BrainShahriar\LlmGateway\Console\CircuitCommand;
use BrainShahriar\LlmGateway\Console\PromptActivateCommand;
use BrainShahriar\LlmGateway\Console\PromptCreateCommand;
use BrainShahriar\LlmGateway\Events\LlmRequestCompleted;
use BrainShahriar\LlmGateway\Events\LlmRequestFailed;
use BrainShahriar\LlmGateway\Listeners\RecordLlmUsage;
use BrainShahriar\LlmGateway\Support\CostCalculator;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;

class LlmGatewayServiceProvider extends ServiceProvider
{
    /**
     * Bind things into the container. Do not resolve other services here:
     * they may not have been registered yet.
     */
    public function register(): void
    {
        // Merge our defaults under the installer's config, so every 'llm.*'
        // key exists even if they never publish config/llm.php.
        $this->mergeConfigFrom(__DIR__.'/../config/llm.php', 'llm');

        $this->app->singleton(LlmManager::class, fn ($app) => new LlmManager($app));

        $this->app->bind(CostCalculator::class, fn ($app) => new CostCalculator(
            (array) $app['config']->get('llm.prices', [])
        ));

        // Deny everyone by default, so an installer who enables the dashboard
        // without defining this gate gets a 403, not an open page. Their own
        // Gate::define('viewLlmDashboard', ...) replaces this one.
        // callAfterResolving waits until the Gate exists instead of resolving
        // it here in register().
        $this->callAfterResolving(Gate::class, function (Gate $gate): void {
            if (! $gate->has('viewLlmDashboard')) {
                $gate->define('viewLlmDashboard', fn ($user = null) => false);
            }
        });
    }

    /**
     * Everything else. By now every service provider has been registered.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/llm.php' => $this->app->configPath('llm.php'),
            ], 'llm-config');

            $this->publishes([
                __DIR__.'/../resources/views' => $this->app->resourcePath('views/vendor/llm'),
            ], 'llm-views');

            $this->commands([
                PromptCreateCommand::class,
                PromptActivateCommand::class,
                CircuitCommand::class,
            ]);
        }

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        // Registering a view namespace exposes nothing on its own. The route
        // below is what stays off until the installer asks for it.
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'llm');

        $config = $this->app->make('config');

        if ($config->get('llm.logging.enabled')) {
            $events = $this->app->make(Dispatcher::class);
            $events->listen(LlmRequestCompleted::class, [RecordLlmUsage::class, 'handleCompleted']);
            $events->listen(LlmRequestFailed::class, [RecordLlmUsage::class, 'handleFailed']);
        }

        // No route exists at all until the installer asks for it.
        if ($config->get('llm.dashboard.enabled')) {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }
    }
}
