<?php

namespace BrainShahriar\LlmGateway\Tests\Providers;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\Message;
use BrainShahriar\LlmGateway\Exceptions\ContentFilteredException;
use BrainShahriar\LlmGateway\Exceptions\InvalidConfigurationException;
use BrainShahriar\LlmGateway\Providers\OpenAiProvider;
use BrainShahriar\LlmGateway\Tests\Contracts\ProviderContractTestCase;
use BrainShahriar\LlmGateway\Tests\Fixtures\Responses;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;

class OpenAiProviderTest extends ProviderContractTestCase
{
    protected function provider(): LlmProvider
    {
        return new OpenAiProvider(['key' => 'sk-test', 'model' => 'gpt-test', 'timeout' => 30]);
    }

    protected function expectedName(): string
    {
        return 'openai';
    }

    protected function endpoint(): string
    {
        return 'api.openai.com/v1/chat/completions';
    }

    protected function successBody(string $content): array
    {
        return Responses::openAi($content);
    }

    protected function streamBody(array $chunks): string
    {
        return Responses::openAiStream($chunks);
    }

    #[Test]
    public function it_sends_the_mapped_request_with_bearer_auth(): void
    {
        Http::fake([$this->endpoint() => Http::response(Responses::openAi('ok'))]);

        $this->provider()->generate(new LlmRequest(
            messages: [Message::system('Be brief.'), Message::user('Hi')],
            temperature: 0.2,
            maxTokens: 50,
            jsonSchema: ['type' => 'object'],
        ));

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://api.openai.com/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer sk-test')
                && $request['model'] === 'gpt-test'
                && $request['messages'] === [
                    ['role' => 'system', 'content' => 'Be brief.'],
                    ['role' => 'user', 'content' => 'Hi'],
                ]
                && $request['temperature'] === 0.2
                && $request['max_completion_tokens'] === 50
                && $request['response_format'] === ['type' => 'json_object'];
        });
    }

    #[Test]
    public function it_reports_the_model_that_actually_answered(): void
    {
        Http::fake([$this->endpoint() => Http::response(Responses::openAi('ok', model: 'gpt-test-2026-01-15'))]);

        $this->assertSame('gpt-test-2026-01-15', $this->provider()->generate($this->request())->model);
    }

    #[Test]
    public function it_omits_optional_parameters_that_were_not_set(): void
    {
        Http::fake([$this->endpoint() => Http::response(Responses::openAi('ok'))]);

        $this->provider()->generate($this->request());

        Http::assertSent(fn (Request $request) => ! isset($request['temperature'])
            && ! isset($request['max_completion_tokens'])
            && ! isset($request['response_format']));
    }

    #[Test]
    public function it_names_the_env_variable_when_the_key_is_missing(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('OPENAI_API_KEY');

        new OpenAiProvider(['key' => null, 'model' => 'gpt-test']);
    }

    #[Test]
    public function it_names_the_env_variable_when_no_model_is_set(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('OPENAI_MODEL');

        (new OpenAiProvider(['key' => 'sk-test']))->generate($this->request());
    }

    #[Test]
    public function a_refusal_is_an_exception_not_an_empty_string(): void
    {
        $body = Responses::openAi('');
        $body['choices'][0]['message'] = ['role' => 'assistant', 'content' => null, 'refusal' => 'I cannot help with that.'];
        Http::fake([$this->endpoint() => Http::response($body)]);

        $this->expectException(ContentFilteredException::class);
        $this->expectExceptionMessage('I cannot help with that.');

        $this->provider()->generate($this->request());
    }

    #[Test]
    public function it_supports_openai_compatible_apis_via_base_url(): void
    {
        Http::fake(['llm.internal.test/v1/chat/completions' => Http::response(Responses::openAi('ok'))]);

        $provider = new OpenAiProvider(['key' => 'k', 'model' => 'm', 'base_url' => 'https://llm.internal.test/v1/'], 'internal');

        $this->assertSame('internal', $provider->generate($this->request())->provider);
    }
}
