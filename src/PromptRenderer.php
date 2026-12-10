<?php

namespace BrainShahriar\LlmGateway;

use BrainShahriar\LlmGateway\Exceptions\MissingPromptVariableException;
use InvalidArgumentException;
use Stringable;

/**
 * Fills {{ placeholders }} in a prompt template.
 */
final class PromptRenderer
{
    private const PLACEHOLDER = '/\{\{\s*([A-Za-z_][A-Za-z0-9_.]*)\s*\}\}/';

    /**
     * @param  array<string, mixed>  $variables
     *
     * @throws MissingPromptVariableException naming EVERY missing placeholder at once
     */
    public function render(string $template, array $variables): string
    {
        // A missing variable is an error, not an empty string. Silently
        // sending "Hello , your order..." makes the model produce something
        // odd that takes an hour to trace back here.
        $missing = $this->missing($template, $variables);

        if ($missing !== []) {
            throw new MissingPromptVariableException($missing);
        }

        // Variables the template does not use are allowed on purpose: callers
        // often pass one shared context array to several prompts.

        // One pass, so a value that itself contains "{{ x }}" (for example a
        // customer's message) is inserted as text and never rendered again.
        return (string) preg_replace_callback(
            self::PLACEHOLDER,
            fn (array $match) => $this->stringify($match[1], $variables[$match[1]]),
            $template,
        );
    }

    /**
     * The placeholders in $template that have no value in $variables.
     *
     * @param  array<string, mixed>  $variables
     * @return list<string>
     */
    public function missing(string $template, array $variables): array
    {
        return array_values(array_unique(array_filter(
            $this->placeholders($template),
            fn (string $name) => ! array_key_exists($name, $variables),
        )));
    }

    /**
     * @return list<string>
     */
    public function placeholders(string $template): array
    {
        preg_match_all(self::PLACEHOLDER, $template, $matches);

        return $matches[1];
    }

    private function stringify(string $name, mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value) => (string) $value,
            is_bool($value) => $value ? 'true' : 'false',
            $value instanceof Stringable => (string) $value,
            default => throw new InvalidArgumentException(
                "Prompt variable [{$name}] must be a string, number, boolean or Stringable; got ".get_debug_type($value).'.'
            ),
        };
    }
}
