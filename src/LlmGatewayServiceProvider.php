<?php

namespace BrainShahriar\LlmGateway;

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
    }

    /**
     * Everything else. By now every service provider has been registered.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/llm.php' => config_path('llm.php'),
            ], 'llm-config');
        }

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}
