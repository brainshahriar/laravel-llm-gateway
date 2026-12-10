<?php

namespace BrainShahriar\LlmGateway\Exceptions;

use Throwable;

/**
 * The model's output could not be decoded as JSON, or did not match the
 * requested JSON Schema, after every correction attempt.
 */
class SchemaValidationException extends LlmException
{
    /**
     * @param  string  $rawOutput  the last thing the model returned, untouched
     * @param  list<string>  $errors  the parse or validation errors for that output
     */
    public function __construct(
        string $message,
        public readonly string $rawOutput,
        public readonly array $errors = [],
        public readonly int $attempts = 1,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
