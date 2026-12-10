<?php

namespace BrainShahriar\LlmGateway\StructuredOutput;

use BrainShahriar\LlmGateway\Exceptions\SchemaValidationException;
use JsonException;

/**
 * Pulls JSON out of what a model actually returns: often wrapped in a
 * ```json fence, sometimes with a sentence of commentary around it.
 */
final class JsonExtractor
{
    /**
     * @return array<mixed>
     *
     * @throws SchemaValidationException when no JSON object or array can be decoded
     */
    public function extract(string $raw): array
    {
        $decoded = json_decode($this->extractJson($raw), true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * The JSON text inside $raw, guaranteed to decode to an object or array.
     *
     * @throws SchemaValidationException
     */
    public function extractJson(string $raw): string
    {
        $text = trim($raw);

        // 1. A markdown fence: ```json ... ``` (or just ``` ... ```).
        if (preg_match('/```(?:json|JSON)?\s*(.*?)```/s', $text, $fence) === 1) {
            $text = trim($fence[1]);
        }

        // 2. The whole text is JSON.
        $error = $this->decodeError($text);

        if ($error === null) {
            return $text;
        }

        // 3. Commentary around it: take the outermost balanced {...} or [...].
        $candidate = $this->outermostBalanced($text);

        if ($candidate !== null && $this->decodeError($candidate) === null) {
            return $candidate;
        }

        throw new SchemaValidationException(
            "The model did not return valid JSON: {$error}",
            $raw,
            ["invalid JSON: {$error}"],
        );
    }

    /**
     * Null if $text decodes to an object or array, otherwise the reason.
     */
    private function decodeError(string $text): ?string
    {
        try {
            $decoded = json_decode($text, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            return $e->getMessage();
        }

        return is_array($decoded) || is_object($decoded) ? null : 'expected a JSON object or array';
    }

    /**
     * From the first { or [ to its matching closer, ignoring brackets inside
     * strings.
     */
    private function outermostBalanced(string $text): ?string
    {
        $start = strcspn($text, '{[');

        if ($start === strlen($text)) {
            return null;
        }

        $depth = 0;
        $inString = false;
        $escaped = false;

        for ($i = $start, $length = strlen($text); $i < $length; $i++) {
            $char = $text[$i];

            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($char === '"') {
                $inString = true;
            } elseif ($char === '{' || $char === '[') {
                $depth++;
            } elseif ($char === '}' || $char === ']') {
                $depth--;

                if ($depth === 0) {
                    return substr($text, $start, $i - $start + 1);
                }
            }
        }

        return null;
    }
}
