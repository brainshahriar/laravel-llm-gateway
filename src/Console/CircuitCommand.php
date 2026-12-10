<?php

namespace BrainShahriar\LlmGateway\Console;

use BrainShahriar\LlmGateway\LlmManager;
use Illuminate\Console\Command;

final class CircuitCommand extends Command
{
    protected $signature = 'llm:circuit
        {provider : The provider name, e.g. openai}
        {--reset : Close the circuit and clear its failure count}';

    protected $description = 'Show, or reset, the circuit breaker state of a provider';

    public function handle(LlmManager $llm): int
    {
        $provider = (string) $this->argument('provider');

        if (! in_array($provider, $llm->configuredProviders(), true)) {
            $this->components->warn("[{$provider}] is not a configured provider. Configured: ".implode(', ', $llm->configuredProviders()));
        }

        $breaker = $llm->circuitBreaker($provider);

        if ($this->option('reset')) {
            $breaker->reset();
            $this->components->info("Circuit for [{$provider}] reset: closed, 0 failures.");

            return self::SUCCESS;
        }

        $this->table(
            ['Provider', 'State', 'Recent failures', 'Seconds until trial request'],
            [[$provider, $breaker->state(), $breaker->failures(), $breaker->secondsRemaining()]],
        );

        return self::SUCCESS;
    }
}
