<?php

namespace BrainShahriar\LlmGateway\StructuredOutput;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;

/**
 * Validates decoded JSON against a JSON Schema and returns precise,
 * human-readable errors. These strings are sent back to the model as its
 * correction instructions, so they must say exactly what is wrong and where.
 */
final class SchemaValidator
{
    /**
     * @param  mixed  $data  decoded JSON. Prefer objects (json_decode(..., false)):
     *                       arrays cannot tell an empty object {} from an empty list [].
     * @param  array<string, mixed>  $schema
     * @return list<string> errors like "/items/0/priority: expected one of [low, high], got 'very high'";
     *                      an empty list means valid
     */
    public function validate(mixed $data, array $schema): array
    {
        $validator = new Validator;
        $validator->setMaxErrors(20);

        $result = $validator->validate(
            self::toJsonValue($data),
            json_decode(json_encode($schema, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR),
        );

        $error = $result->error();

        if ($error === null) {
            return [];
        }

        $messages = [];
        $this->collect($error, $messages);

        return array_values(array_unique($messages));
    }

    /**
     * Report the leaves of the error tree: they are the specific problems.
     *
     * @param  list<string>  $messages
     */
    private function collect(ValidationError $error, array &$messages): void
    {
        $children = $error->subErrors();

        if ($children === []) {
            $messages[] = $this->describe($error);

            return;
        }

        foreach ($children as $child) {
            $this->collect($child, $messages);
        }
    }

    private function describe(ValidationError $error): string
    {
        $path = '/'.implode('/', array_map('strval', $error->data()->fullPath()));
        $value = $error->data()->value();
        $args = $error->args();
        $schema = $error->schema()->info()->data();

        $message = match ($error->keyword()) {
            'enum' => sprintf(
                'expected one of [%s], got %s',
                implode(', ', array_map(self::bare(...), is_object($schema) && is_array($schema->enum ?? null) ? $schema->enum : [])),
                self::show($value),
            ),
            'const' => sprintf('expected %s, got %s', self::show($args['const'] ?? null), self::show($value)),
            'type' => sprintf('expected type %s, got %s', implode(' or ', (array) ($args['expected'] ?? [])), self::bare($args['type'] ?? 'unknown')),
            'required' => sprintf('missing required property %s', implode(', ', array_map(fn ($p) => "'{$p}'", (array) ($args['missing'] ?? [])))),
            'additionalProperties' => sprintf('unexpected property %s', implode(', ', array_map(fn ($p) => "'{$p}'", (array) ($args['properties'] ?? [])))),
            default => (new ErrorFormatter)->formatErrorMessage($error),
        };

        return "{$path}: {$message}";
    }

    /**
     * Arrays become objects/lists the way JSON would decode them.
     */
    private static function toJsonValue(mixed $data): mixed
    {
        return is_array($data)
            ? json_decode(json_encode($data, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR)
            : $data;
    }

    private static function show(mixed $value): string
    {
        return is_string($value) ? "'{$value}'" : (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function bare(mixed $value): string
    {
        return is_string($value) ? $value : (string) json_encode($value);
    }
}
