<?php

namespace BrainShahriar\LlmGateway\Tests\Prompts;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\Message;
use BrainShahriar\LlmGateway\Exceptions\LlmException;
use BrainShahriar\LlmGateway\Exceptions\MissingPromptVariableException;
use BrainShahriar\LlmGateway\Exceptions\PromptNotFoundException;
use BrainShahriar\LlmGateway\Facades\Llm;
use BrainShahriar\LlmGateway\Models\Prompt;
use BrainShahriar\LlmGateway\Tests\Fixtures\Responses;
use BrainShahriar\LlmGateway\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;

class PendingLlmRequestTest extends TestCase
{
    use RefreshDatabase;

    private function createPrompt(string $template, ?string $system = null): Prompt
    {
        $prompt = Prompt::query()->create(['key' => 'support.reply']);
        $version = $prompt->newVersion($template, $system === null ? [] : ['system' => $system]);
        $prompt->activate($version->version);

        return $prompt;
    }

    #[Test]
    public function the_builder_produces_the_expected_request(): void
    {
        $this->createPrompt('Customer {{ customer }} reports: {{ issue }}');
        Llm::fake(['ok']);

        Llm::prompt('support.reply')
            ->with(['customer' => 'Sam'])
            ->with(['issue' => 'late delivery'])
            ->system('You are a support agent.')
            ->model('gpt-special')
            ->temperature(0.4)
            ->maxTokens(200)
            ->meta(['ticket_id' => 7])
            ->generate();

        Llm::assertSent(fn (LlmRequest $request) => $request->messages == [
            Message::system('You are a support agent.'),
            Message::user('Customer Sam reports: late delivery'),
        ]
            && $request->model === 'gpt-special'
            && $request->temperature === 0.4
            && $request->maxTokens === 200
            && $request->metadata === ['ticket_id' => 7, 'prompt_key' => 'support.reply', 'prompt_version' => 1]);
        Llm::assertPromptUsed('support.reply');
    }

    #[Test]
    public function a_system_prompt_stored_with_the_version_is_rendered_and_used(): void
    {
        $this->createPrompt('Issue: {{ issue }}', system: 'You help {{ customer }}.');
        Llm::fake();

        Llm::prompt('support.reply')->with(['customer' => 'Sam', 'issue' => 'x'])->generate();

        Llm::assertSent(fn (LlmRequest $request) => $request->messages[0]->content === 'You help Sam.');
    }

    #[Test]
    public function the_active_version_is_used_and_rollback_takes_effect_immediately(): void
    {
        $prompt = $this->createPrompt('version one');
        $prompt->newVersion('version two');
        $prompt->activate(2);
        Llm::fake();

        Llm::prompt('support.reply')->generate();
        $prompt->activate(1);
        Llm::prompt('support.reply')->generate();

        [$first, $second] = Llm::recorded();
        $this->assertSame('version two', $first->messages[0]->content);
        $this->assertSame('version one', $second->messages[0]->content);
    }

    #[Test]
    public function the_step_0b_line_works(): void
    {
        $this->createPrompt('Customer {{ customer }}: {{ issue }}');
        Llm::fake(['{"reply": "Sorry about the delay, Sam.", "priority": "high"}']);

        $reply = Llm::prompt('support.reply')
            ->with(['customer' => 'Sam', 'issue' => 'late delivery'])
            ->asJson([
                'type' => 'object',
                'required' => ['reply', 'priority'],
                'properties' => [
                    'reply' => ['type' => 'string'],
                    'priority' => ['enum' => ['low', 'high']],
                ],
            ])
            ->generate();

        $this->assertSame(['reply' => 'Sorry about the delay, Sam.', 'priority' => 'high'], $reply->json());
    }

    #[Test]
    public function using_switches_the_driver_for_one_call(): void
    {
        Http::fake([
            'api.openai.com/*' => Http::response(Responses::openAi('from openai')),
            'generativelanguage.googleapis.com/*' => Http::response(Responses::gemini('from gemini')),
        ]);

        $this->assertSame('from gemini', Llm::raw('Hi')->using('gemini')->generate()->content);
        $this->assertSame('from openai', Llm::raw('Hi')->generate()->content);

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'generativelanguage.googleapis.com'));
    }

    #[Test]
    public function a_missing_variable_fails_before_anything_is_sent(): void
    {
        $this->createPrompt('Hi {{ customer }}');
        Llm::fake();

        try {
            Llm::prompt('support.reply')->generate();
            $this->fail('Expected MissingPromptVariableException.');
        } catch (MissingPromptVariableException) {
            Llm::assertNothingSent();
        }
    }

    #[Test]
    public function missing_variables_in_the_template_and_the_system_prompt_are_reported_together(): void
    {
        $this->createPrompt('Issue: {{ issue }}', system: 'You work for {{ company }}.');
        Llm::fake();

        try {
            Llm::prompt('support.reply')->with(['customer' => 'Sam'])->generate();
            $this->fail('Expected MissingPromptVariableException.');
        } catch (MissingPromptVariableException $e) {
            $this->assertSame(['issue', 'company'], $e->missing);
        }
    }

    #[Test]
    public function an_unknown_prompt_key_says_how_to_create_it(): void
    {
        Llm::fake();

        $this->expectException(PromptNotFoundException::class);
        $this->expectExceptionMessage('php artisan llm:prompt:create nope');

        Llm::prompt('nope')->generate();
    }

    #[Test]
    public function as_json_cannot_be_streamed(): void
    {
        Llm::fake();

        $this->expectException(LlmException::class);

        Llm::raw('x')->asJson(['type' => 'object'])->stream();
    }
}
