<?php

namespace BrainShahriar\LlmGateway\Tests\Providers;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\Message;
use BrainShahriar\LlmGateway\Exceptions\ContentFilteredException;
use BrainShahriar\LlmGateway\Exceptions\ProviderException;
use BrainShahriar\LlmGateway\Providers\GeminiProvider;
use BrainShahriar\LlmGateway\Tests\Contracts\ProviderContractTestCase;
use BrainShahriar\LlmGateway\Tests\Fixtures\Responses;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;

class GeminiProviderTest extends ProviderContractTestCase
{
    protected function provider(): LlmProvider
    {
        return new GeminiProvider(['key' => 'g-test', 'model' => 'gemini-test', 'timeout' => 30]);
    }

    protected function expectedName(): string
    {
        return 'gemini';
    }

    protected function endpoint(): string
    {
        return 'generativelanguage.googleapis.com/*';
    }

    protected function successBody(string $content): array
    {
        return Responses::gemini($content);
    }

    protected function streamBody(array $chunks): string
    {
        return Responses::geminiStream($chunks);
    }

    #[Test]
    public function it_maps_messages_to_geminis_format(): void
    {
        Http::fake([$this->endpoint() => Http::response(Responses::gemini('ok'))]);

        $this->provider()->generate(new LlmRequest(
            messages: [
                Message::system('Be brief.'),
                Message::user('Hi'),
                Message::assistant('Hello!'),
                Message::user('How are you?'),
            ],
            temperature: 0.3,
            maxTokens: 64,
            jsonSchema: ['type' => 'object'],
        ));

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-test:generateContent'
                && $request->hasHeader('x-goog-api-key', 'g-test')
                && $request['systemInstruction'] === ['parts' => [['text' => 'Be brief.']]]
                && $request['contents'] === [
                    ['role' => 'user', 'parts' => [['text' => 'Hi']]],
                    ['role' => 'model', 'parts' => [['text' => 'Hello!']]],
                    ['role' => 'user', 'parts' => [['text' => 'How are you?']]],
                ]
                && $request['generationConfig'] === [
                    'temperature' => 0.3,
                    'maxOutputTokens' => 64,
                    'responseMimeType' => 'application/json',
                ];
        });
    }

    #[Test]
    public function a_blocked_prompt_with_no_candidates_throws_with_the_reason(): void
    {
        Http::fake([$this->endpoint() => Http::response([
            'promptFeedback' => ['blockReason' => 'SAFETY'],
            'usageMetadata' => ['promptTokenCount' => 8],
        ])]);

        try {
            $this->provider()->generate($this->request());
            $this->fail('Expected a ContentFilteredException.');
        } catch (ContentFilteredException $e) {
            $this->assertSame('SAFETY', $e->reason);
            $this->assertInstanceOf(ProviderException::class, $e);
            $this->assertFalse($e->isRetryable());
        }
    }

    #[Test]
    public function a_safety_stopped_answer_throws_instead_of_returning_an_empty_string(): void
    {
        Http::fake([$this->endpoint() => Http::response([
            'candidates' => [['content' => ['parts' => []], 'finishReason' => 'SAFETY']],
        ])]);

        $this->expectException(ContentFilteredException::class);
        $this->expectExceptionMessage('finishReason: SAFETY');

        $this->provider()->generate($this->request());
    }

    #[Test]
    public function an_empty_answer_for_another_reason_still_throws(): void
    {
        Http::fake([$this->endpoint() => Http::response([
            'candidates' => [['content' => ['parts' => []], 'finishReason' => 'MAX_TOKENS']],
        ])]);

        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('finishReason: MAX_TOKENS');

        $this->provider()->generate($this->request());
    }

    #[Test]
    public function thinking_parts_are_excluded_and_thinking_tokens_count_as_output(): void
    {
        $body = Responses::gemini('Answer.');
        array_unshift($body['candidates'][0]['content']['parts'], ['text' => 'Let me think...', 'thought' => true]);
        $body['usageMetadata']['thoughtsTokenCount'] = 20;
        Http::fake([$this->endpoint() => Http::response($body)]);

        $response = $this->provider()->generate($this->request());

        $this->assertSame('Answer.', $response->content);
        $this->assertSame(25, $response->usage->outputTokens);
    }

    #[Test]
    public function it_streams_from_the_sse_endpoint(): void
    {
        Http::fake([$this->endpoint() => Http::response(Responses::geminiStream(['a', 'b']))]);

        iterator_to_array($this->provider()->stream($this->request()));

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/models/gemini-test:streamGenerateContent?alt=sse'));
    }
}
