<?php

namespace BrainShahriar\LlmGateway\Support;

use BrainShahriar\LlmGateway\Data\TokenUsage;

/**
 * Cost is computed, not returned: providers report token counts, and we
 * multiply by the price table in config('llm.prices').
 */
final class CostCalculator
{
    /**
     * @param  array<mixed>  $prices  model => ['input' => x, 'output' => y],
     *                                in USD per 1,000,000 tokens
     */
    public function __construct(private array $prices) {}

    /**
     * Null for a model with no configured price. Never a guess, and never 0:
     * a 0 would show up on the dashboard as "free".
     */
    public function calculate(string $model, TokenUsage $usage): ?float
    {
        $price = $this->priceFor($model);

        if ($price === null) {
            return null;
        }

        return round(
            ($usage->inputTokens * $price['input'] + $usage->outputTokens * $price['output']) / 1_000_000,
            6,
        );
    }

    /**
     * An exact match first. Otherwise the longest configured name that the
     * model starts with, followed by "-": providers often answer with a dated
     * snapshot ("some-model-2026-01-15") when you asked for "some-model".
     *
     * @return array{input: float, output: float}|null
     */
    public function priceFor(string $model): ?array
    {
        $match = null;

        if (array_key_exists($model, $this->prices)) {
            $match = $model;
        } else {
            foreach (array_keys($this->prices) as $name) {
                $name = (string) $name;

                if (str_starts_with($model, $name.'-') && ($match === null || strlen($name) > strlen($match))) {
                    $match = $name;
                }
            }
        }

        $price = $match === null ? null : $this->prices[$match];

        if (! is_array($price) || ! is_numeric($price['input'] ?? null) || ! is_numeric($price['output'] ?? null)) {
            return null;
        }

        return ['input' => (float) $price['input'], 'output' => (float) $price['output']];
    }
}
