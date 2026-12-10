<?php

namespace BrainShahriar\LlmGateway\Tests\Fixtures;

/**
 * Realistic response bodies, shaped like the real APIs return them.
 */
final class Responses
{
    /**
     * @return array<string, mixed>
     */
    public static function openAi(string $content, string $model = 'gpt-test-2026-01-15', int $in = 12, int $out = 5): array
    {
        return [
            'id' => 'chatcmpl-test123',
            'object' => 'chat.completion',
            'created' => 1765000000,
            'model' => $model,
            'choices' => [[
                'index' => 0,
                'message' => ['role' => 'assistant', 'content' => $content, 'refusal' => null],
                'finish_reason' => 'stop',
            ]],
            'usage' => ['prompt_tokens' => $in, 'completion_tokens' => $out, 'total_tokens' => $in + $out],
        ];
    }

    /**
     * @param  list<string>  $chunks
     */
    public static function openAiStream(array $chunks, int $in = 3, int $out = 2): string
    {
        $events = [];

        foreach ($chunks as $chunk) {
            $events[] = 'data: '.json_encode(['model' => 'gpt-test-2026-01-15', 'choices' => [['index' => 0, 'delta' => ['content' => $chunk]]]]);
        }

        $events[] = 'data: '.json_encode(['model' => 'gpt-test-2026-01-15', 'choices' => [], 'usage' => ['prompt_tokens' => $in, 'completion_tokens' => $out]]);
        $events[] = 'data: [DONE]';

        return implode("\n\n", $events)."\n\n";
    }

    /**
     * @return array<string, mixed>
     */
    public static function gemini(string $content, int $in = 12, int $out = 5): array
    {
        return [
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => $content]]],
                'finishReason' => 'STOP',
                'index' => 0,
            ]],
            'usageMetadata' => ['promptTokenCount' => $in, 'candidatesTokenCount' => $out, 'totalTokenCount' => $in + $out],
            'modelVersion' => 'gemini-test-001',
        ];
    }

    /**
     * @param  list<string>  $chunks
     */
    public static function geminiStream(array $chunks): string
    {
        $events = [];
        $sent = 0;

        foreach ($chunks as $chunk) {
            $sent++;
            $events[] = 'data: '.json_encode([
                'candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => $chunk]]]]],
                'usageMetadata' => ['promptTokenCount' => 3, 'candidatesTokenCount' => $sent],
                'modelVersion' => 'gemini-test-001',
            ]);
        }

        return implode("\r\n\r\n", $events)."\r\n\r\n";
    }

    /**
     * @return array<string, mixed>
     */
    public static function error(string $message): array
    {
        return ['error' => ['message' => $message, 'type' => 'test_error']];
    }
}
