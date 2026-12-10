<?php

namespace BrainShahriar\LlmGateway\StructuredOutput;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Data\Message;
use BrainShahriar\LlmGateway\Data\TokenUsage;
use BrainShahriar\LlmGateway\Exceptions\SchemaValidationException;

/**
 * Ask for JSON, check it, and if it is wrong, show the model its own
 * mistake and ask again:
 *
 *  1. send the request with the schema in a system message
 *  2. strip markdown fences, decode       -> fails? correction attempt
 *  3. validate against the JSON Schema     -> fails? correction attempt
 *  4. out of attempts                      -> SchemaValidationException
 */
final class StructuredGenerator
{
    public function __construct(
        private JsonExtractor $extractor = new JsonExtractor,
        private SchemaValidator $validator = new SchemaValidator,
    ) {}

    /**
     * @param  array<string, mixed>  $schema
     */
    public function generate(LlmProvider $provider, LlmRequest $request, array $schema, int $maxAttempts = 3): LlmResponse
    {
        $maxAttempts = max(1, $maxAttempts);
        $request = $this->withInstructions($request->withJsonSchema($schema), $schema);

        $usage = TokenUsage::zero();
        $cost = 0.0;
        $costKnown = true;
        $raw = '';
        $errors = [];

        // This attempt counter is SEPARATE from the transport retries in
        // RetryingProvider. A 429 means "send the identical request again
        // later" and is retried inside $provider->generate(). A schema failure
        // means "send a different, corrected request now" and is handled here.
        // With one shared counter, a rate-limited call would eat the attempts
        // the schema correction needs.
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $response = $provider->generate($request);

            // Every attempt was paid for, so report the total.
            $usage = $usage->plus($response->usage);
            $costKnown = $costKnown && $response->costUsd !== null;
            $cost += $response->costUsd ?? 0.0;
            $raw = $response->content;

            try {
                $json = $this->extractor->extractJson($raw);
                $decoded = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
                $errors = $this->validator->validate($decoded, $schema);
            } catch (SchemaValidationException $e) {
                $decoded = null;
                $errors = $e->errors;
            }

            if ($errors === []) {
                return $response
                    ->withContent((string) json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
                    ->withUsage($usage)
                    ->withCostUsd($costKnown ? round($cost, 6) : null)
                    ->withMetadata(['structured_attempts' => $attempt]);
            }

            $request = $request->withAppendedMessages(
                Message::assistant($raw),
                Message::user($this->correction($errors)),
            );
        }

        throw new SchemaValidationException(
            sprintf('The model did not return JSON matching the schema after %d attempt(s): %s', $maxAttempts, implode('; ', $errors)),
            $raw,
            $errors,
            $maxAttempts,
        );
    }

    /**
     * Add the schema as a system message, after any existing system
     * messages and before the conversation.
     *
     * @param  array<string, mixed>  $schema
     */
    private function withInstructions(LlmRequest $request, array $schema): LlmRequest
    {
        $instruction = Message::system(
            "Respond with a single JSON value that matches this JSON Schema. Output only the JSON: no markdown fences, no comments, no explanation.\n\n"
            ."JSON Schema:\n".json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );

        $messages = $request->messages;
        $position = 0;

        while (isset($messages[$position]) && $messages[$position]->role === Message::SYSTEM) {
            $position++;
        }

        array_splice($messages, $position, 0, [$instruction]);

        return $request->withMessages(...$messages);
    }

    /**
     * @param  list<string>  $errors
     */
    private function correction(array $errors): string
    {
        return "Your previous reply did not match the required JSON Schema. Problems:\n- "
            .implode("\n- ", $errors)
            ."\n\nReply again with only the corrected JSON.";
    }
}
