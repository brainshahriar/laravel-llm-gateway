<?php

namespace BrainShahriar\LlmGateway\Tests;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Exceptions\RateLimitException;
use BrainShahriar\LlmGateway\Facades\Llm;
use BrainShahriar\LlmGateway\Jobs\GenerateLlmResponse;
use BrainShahriar\LlmGateway\Models\Prompt;
use BrainShahriar\LlmGateway\Tests\Fixtures\RecordingHandler;
use BrainShahriar\LlmGateway\Tests\Fixtures\Responses;
use BrainShahriar\LlmGateway\Tests\Fixtures\ScriptedProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;

/**
 * The code samples in README.md, run against the real package. If one of
 * these fails, the README is wrong: fix both together.
 */
class ReadmeExamplesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $file = tempnam(sys_get_temp_dir(), 'prompt');
        file_put_contents($file, "Customer {{ customer }} wrote:\n\n{{ issue }}\n\nWrite a short, friendly reply.");

        $this->artisan('llm:prompt:create', [
            'key' => 'support.reply',
            '--from' => $file,
            '--system' => 'You are a polite support agent for {{ company }}.',
        ])->assertSuccessful();

        unlink($file);
    }

    #[Test]
    public function the_opening_example(): void
    {
        Llm::fake(['```json
{"priority": "high"}
```']);
        $ticket = (object) ['body' => 'My parcel is two weeks late.'];

        $result = Llm::raw("Classify this support ticket: {$ticket->body}")
            ->asJson(['type' => 'object', 'required' => ['priority'], 'properties' => ['priority' => ['enum' => ['low', 'high']]]])
            ->generate()
            ->json();

        $this->assertSame(['priority' => 'high'], $result);
    }

    #[Test]
    public function making_requests(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(Responses::gemini('Parcel is late.'))]);
        $ticket = (object) ['id' => 5, 'body' => 'My parcel is late.'];

        $response = Llm::raw('Summarise this ticket in one sentence: '.$ticket->body)
            ->system('You are a concise support assistant.')
            ->using('gemini')
            ->model('a-specific-model')
            ->temperature(0.2)
            ->maxTokens(300)
            ->meta(['ticket_id' => $ticket->id])
            ->generate();

        $this->assertSame('Parcel is late.', $response->content);
        $this->assertSame('gemini', $response->provider);
        $this->assertSame(12, $response->usage->inputTokens);
        $this->assertNull($response->costUsd);
    }

    #[Test]
    public function versioned_prompts(): void
    {
        Llm::fake(['Hi Sam!']);

        $reply = Llm::prompt('support.reply')
            ->with(['customer' => 'Sam', 'issue' => 'Late parcel', 'company' => 'Acme'])
            ->generate();

        $this->assertSame('Hi Sam!', $reply->content);
        Llm::assertSent(fn (LlmRequest $request) => $request->messages[0]->content === 'You are a polite support agent for Acme.');

        $prompt = Prompt::findByKey('support.reply');
        $version = $prompt?->newVersion('New template', ['system' => 'You are a polite support agent.']);
        $prompt?->activate((int) $version?->version);

        $this->assertSame(2, Prompt::findByKey('support.reply')?->active_version);
    }

    #[Test]
    public function structured_output(): void
    {
        Llm::fake(['{"reply": "Sorry about the delay!", "priority": "high"}']);
        $schema = [
            'type' => 'object',
            'required' => ['reply', 'priority'],
            'properties' => [
                'reply' => ['type' => 'string'],
                'priority' => ['enum' => ['low', 'medium', 'high']],
            ],
        ];

        $response = Llm::prompt('support.reply')
            ->with(['customer' => 'Sam', 'issue' => 'My parcel is late', 'company' => 'Acme'])
            ->asJson($schema)
            ->generate();

        $this->assertSame(['reply' => 'Sorry about the delay!', 'priority' => 'high'], $response->json());
    }

    #[Test]
    public function streaming_returns_the_full_response_at_the_end(): void
    {
        Llm::fake(['Hello there']);

        $stream = Llm::raw('Hello')->stream();

        foreach ($stream as $chunk) {
            //
        }

        $this->assertInstanceOf(LlmResponse::class, $stream->getReturn());
    }

    #[Test]
    public function a_custom_driver(): void
    {
        Llm::extend('internal', fn ($app, array $config, string $name) => new ScriptedProvider($name, ['from internal']));

        $this->assertSame('from internal', Llm::raw('Hello')->using('internal')->generate()->content);
    }

    #[Test]
    public function queueing(): void
    {
        Queue::fake();

        Llm::prompt('support.reply')
            ->with(['customer' => 'Sam', 'issue' => 'Late', 'company' => 'Acme'])
            ->onQueue('llm')
            ->queue(RecordingHandler::class, ['ticketId' => 5]);

        Queue::assertPushedOn('llm', GenerateLlmResponse::class);
    }

    #[Test]
    public function testing_your_app(): void
    {
        Llm::fake(['{"reply": "Sorry about the delay!", "priority": "high"}']);

        Llm::prompt('support.reply')
            ->with(['customer' => 'Sam', 'issue' => 'late delivery', 'company' => 'Acme'])
            ->asJson(['type' => 'object'])
            ->generate();

        Llm::assertSentTimes(1);
        Llm::assertPromptUsed('support.reply');
        Llm::assertSentContaining('late delivery');
        Llm::assertSent(fn (LlmRequest $request, string $provider) => $request->jsonSchema !== null);

        Llm::fake([new RateLimitException('Too many requests', retryAfterSeconds: 30)]);
        $this->expectException(RateLimitException::class);
        Llm::raw('x')->generate();
    }

    #[Test]
    public function nothing_sent(): void
    {
        Llm::fake();

        Llm::assertNothingSent();
    }
}
