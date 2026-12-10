<?php

namespace BrainShahriar\LlmGateway\Tests\Reliability;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\Message;
use BrainShahriar\LlmGateway\Exceptions\CircuitOpenException;
use BrainShahriar\LlmGateway\Exceptions\ContentFilteredException;
use BrainShahriar\LlmGateway\Exceptions\LlmException;
use BrainShahriar\LlmGateway\Exceptions\ProviderException;
use BrainShahriar\LlmGateway\Exceptions\SchemaValidationException;
use BrainShahriar\LlmGateway\Facades\Llm;
use BrainShahriar\LlmGateway\Providers\FallbackProvider;
use BrainShahriar\LlmGateway\Tests\Fixtures\Responses;
use BrainShahriar\LlmGateway\Tests\Fixtures\ScriptedProvider;
use BrainShahriar\LlmGateway\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class FallbackProviderTest extends TestCase
{
    private function request(?string $model = null): LlmRequest
    {
        return new LlmRequest([Message::user('Hi')], model: $model);
    }

    #[Test]
    public function an_open_circuit_falls_back_and_the_response_names_the_fallback(): void
    {
        $primary = new ScriptedProvider('openai', [new CircuitOpenException('openai', 30)]);
        $fallback = new ScriptedProvider('gemini', ['from gemini']);

        $response = (new FallbackProvider($primary, $fallback))->generate($this->request('gpt-special'));

        $this->assertSame('from gemini', $response->content);
        $this->assertSame('gemini', $response->provider);
        $this->assertSame('gemini-model', $response->model);
        $this->assertSame('openai', $response->metadata['fell_back_from']);
        // 'gpt-special' means nothing to Gemini: the fallback uses its own model.
        $this->assertNull($fallback->requests[0]->model);
    }

    /**
     * @return array<string, array{LlmException, bool}>
     */
    public static function failures(): array
    {
        return [
            'circuit open' => [new CircuitOpenException('openai', 10), true],
            'network error' => [new ProviderException('no route', null), true],
            '500' => [new ProviderException('down', 500), true],
            '429 after retries' => [new ProviderException('rate limited', 429), true],
            '401 bad key for this vendor' => [new ProviderException('bad key', 401), true],
            '400 bad request' => [new ProviderException('bad request', 400), false],
            '422 unprocessable' => [new ProviderException('unprocessable', 422), false],
            'content filtered' => [new ContentFilteredException('blocked', 'SAFETY'), false],
            'schema failure' => [new SchemaValidationException('wrong shape', '{}'), false],
        ];
    }

    #[Test]
    #[DataProvider('failures')]
    public function it_falls_back_only_when_the_primary_is_down_or_unusable(LlmException $error, bool $fallsBack): void
    {
        $primary = new ScriptedProvider('openai', [$error]);
        $fallback = new ScriptedProvider('gemini', ['from gemini']);

        try {
            (new FallbackProvider($primary, $fallback))->generate($this->request());
        } catch (LlmException $e) {
            $this->assertSame($error, $e);
        }

        $this->assertSame($fallsBack ? 1 : 0, $fallback->calls);
    }

    #[Test]
    public function it_never_falls_back_twice(): void
    {
        $primary = new ScriptedProvider('openai', [new ProviderException('down', 500)]);
        $fallback = new ScriptedProvider('gemini', [new ProviderException('also down', 503)]);

        $this->expectExceptionMessage('also down');

        try {
            (new FallbackProvider($primary, $fallback))->generate($this->request());
        } finally {
            $this->assertSame(1, $primary->calls);
            $this->assertSame(1, $fallback->calls);
        }
    }

    #[Test]
    public function the_manager_falls_back_to_the_configured_provider_end_to_end(): void
    {
        config(['llm.fallback' => 'gemini']);
        Http::fake([
            'api.openai.com/*' => Http::response(Responses::error('overloaded'), 503),
            'generativelanguage.googleapis.com/*' => Http::response(Responses::gemini('from gemini')),
        ]);

        $response = Llm::raw('Hi')->model('gpt-special')->generate();

        $this->assertSame('from gemini', $response->content);
        $this->assertSame('gemini', $response->provider);
        $this->assertSame('openai', $response->metadata['fell_back_from']);

        // OpenAI was retried 3 times (Retrying sits inside Fallback), then Gemini once,
        // with Gemini's own configured model rather than 'gpt-special'.
        Http::assertSentCount(4);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'models/gemini-test:generateContent'));
    }

    #[Test]
    public function a_stream_falls_back_if_the_primary_fails_before_the_first_chunk(): void
    {
        $primary = new ScriptedProvider('openai', [new ProviderException('down', 500)]);
        $fallback = new ScriptedProvider('gemini', ['streamed answer']);

        $stream = (new FallbackProvider($primary, $fallback))->stream($this->request());

        $this->assertSame('streamed answer', implode('', iterator_to_array($stream, false)));
        $this->assertSame('openai', $stream->getReturn()?->metadata['fell_back_from']);
    }
}
