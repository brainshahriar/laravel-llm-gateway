<?php

namespace BrainShahriar\LlmGateway;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Exceptions\InvalidConfigurationException;
use BrainShahriar\LlmGateway\Exceptions\LlmException;
use BrainShahriar\LlmGateway\Providers\CircuitBreakerProvider;
use BrainShahriar\LlmGateway\Providers\FallbackProvider;
use BrainShahriar\LlmGateway\Providers\GeminiProvider;
use BrainShahriar\LlmGateway\Providers\ObservableProvider;
use BrainShahriar\LlmGateway\Providers\OpenAiProvider;
use BrainShahriar\LlmGateway\Providers\RetryingProvider;
use BrainShahriar\LlmGateway\Support\CircuitBreaker;
use BrainShahriar\LlmGateway\Support\CostCalculator;
use Generator;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Manager;
use Illuminate\Support\Str;

/**
 * Laravel's Manager pattern - the same base class behind Cache::store(),
 * Queue::connection() and Mail::mailer(). It gives us driver(), extend()
 * and default-driver resolution for free.
 */
class LlmManager extends Manager
{
    public function getDefaultDriver(): string
    {
        $default = $this->config->get('llm.default');

        if (! is_string($default) || $default === '') {
            throw new InvalidConfigurationException('No default LLM provider is configured. Set LLM_PROVIDER in your .env file.');
        }

        return $default;
    }

    /**
     * Get a provider by name (or the default), fully decorated.
     *
     * @param  string|null  $driver
     */
    public function driver($driver = null): LlmProvider
    {
        $provider = parent::driver($driver);

        if (! $provider instanceof LlmProvider) {
            throw new LlmException('Driver did not resolve to an LlmProvider.');
        }

        return $provider;
    }

    public function generate(LlmRequest $request): LlmResponse
    {
        return $this->driver()->generate($request);
    }

    /**
     * @return Generator<int, string, mixed, LlmResponse|null>
     */
    public function stream(LlmRequest $request): Generator
    {
        return $this->driver()->stream($request);
    }

    /**
     * Start a request from a stored, versioned prompt template.
     */
    public function prompt(string $key): PendingLlmRequest
    {
        return (new PendingLlmRequest($this))->prompt($key);
    }

    /**
     * Start a request from plain text, skipping templates entirely.
     */
    public function raw(string $text): PendingLlmRequest
    {
        return (new PendingLlmRequest($this))->raw($text);
    }

    /**
     * Every provider name that can be used: configured ones and extend()ed ones.
     *
     * @return list<string>
     */
    public function configuredProviders(): array
    {
        $configured = $this->config->get('llm.providers', []);

        return array_values(array_unique(array_merge(
            array_map('strval', array_keys(is_array($configured) ? $configured : [])),
            array_map('strval', array_keys($this->customCreators)),
        )));
    }

    /**
     * The circuit breaker state for one provider (used by llm:circuit).
     */
    public function circuitBreaker(string $provider): CircuitBreaker
    {
        $store = $this->config->get('llm.circuit_breaker.store');

        return new CircuitBreaker(
            $this->container->make(CacheFactory::class)->store(is_string($store) ? $store : null),
            $provider,
            (int) $this->config->get('llm.circuit_breaker.failures', 5),
            (int) $this->config->get('llm.circuit_breaker.cooldown_seconds', 60),
        );
    }

    /**
     * Build a provider and wrap it in the decorators. Order, outermost first:
     *
     *   Observable( Fallback( CircuitBreaker( Retrying( Driver ) ) ) )
     *
     * Why this order:
     *  - Retrying sits closest to the wire, so a brief blip is absorbed
     *    before anything else sees it.
     *  - CircuitBreaker sits outside the retries, so it counts a failure only
     *    after every retry is exhausted: a real failure, not a blip.
     *  - Fallback sits outside the breaker, so an open circuit (which fails
     *    instantly) switches to the second provider immediately.
     *  - Observable is outermost, so the log sees which provider finally
     *    answered and the total time, including retries and fallback.
     *
     * @param  string  $driver  the provider name
     */
    protected function createDriver($driver): LlmProvider
    {
        $provider = $this->resilient($driver);

        $fallback = $this->config->get('llm.fallback');

        if (is_string($fallback) && $fallback !== '' && $fallback !== $driver) {
            $provider = new FallbackProvider($provider, $this->resilient($fallback));
        }

        return new ObservableProvider(
            $provider,
            $this->container->make(Dispatcher::class),
            $this->container->make(CostCalculator::class),
        );
    }

    /**
     * CircuitBreaker( Retrying( Driver ) ) for one provider. Never includes a
     * FallbackProvider, so a fallback can never fall back again.
     */
    protected function resilient(string $name): LlmProvider
    {
        $provider = $this->concrete($name);

        $times = (int) $this->config->get('llm.retry.times', 3);

        if ($times > 1) {
            $provider = new RetryingProvider(
                $provider,
                $times,
                (int) $this->config->get('llm.retry.base_delay_ms', 500),
                (int) $this->config->get('llm.retry.max_delay_ms', 8000),
            );
        }

        if ($this->config->get('llm.circuit_breaker.enabled', true)) {
            $provider = new CircuitBreakerProvider($provider, $this->circuitBreaker($name));
        }

        return $provider;
    }

    /**
     * The bare driver, with no decorators: an extend() callback if one is
     * registered under the provider's name or its 'driver' type, otherwise
     * a create{Driver}Driver() method below.
     */
    protected function concrete(string $name): LlmProvider
    {
        $config = $this->config->get("llm.providers.{$name}");
        $config = is_array($config) ? $config : [];
        $type = is_string($config['driver'] ?? null) ? $config['driver'] : $name;

        foreach (array_unique([$name, $type]) as $key) {
            if (isset($this->customCreators[$key])) {
                $provider = $this->customCreators[$key]($this->container, $config, $name);

                if (! $provider instanceof LlmProvider) {
                    throw new LlmException("The Llm::extend() callback for [{$key}] must return an instance of ".LlmProvider::class.'.');
                }

                return $provider;
            }
        }

        if ($config === []) {
            $known = $this->configuredProviders();

            throw new LlmException(sprintf(
                'LLM provider [%s] is not configured. Configured providers: %s. '
                .'Add it under "providers" in config/llm.php, or register it with Llm::extend().',
                $name,
                $known === [] ? 'none' : implode(', ', $known),
            ));
        }

        $method = 'create'.Str::studly($type).'Driver';

        if (! method_exists($this, $method)) {
            throw new LlmException(
                "Provider [{$name}] uses driver [{$type}], which does not exist. "
                ."Built-in drivers: openai, gemini. Register others with Llm::extend('{$type}', ...)."
            );
        }

        return $this->{$method}($config, $name);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createOpenaiDriver(array $config, string $name): LlmProvider
    {
        return new OpenAiProvider($config, $name);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createGeminiDriver(array $config, string $name): LlmProvider
    {
        return new GeminiProvider($config, $name);
    }
}
