<?php

namespace BrainShahriar\LlmGateway\Tests\StructuredOutput;

use BrainShahriar\LlmGateway\Exceptions\SchemaValidationException;
use BrainShahriar\LlmGateway\Facades\Llm;
use BrainShahriar\LlmGateway\Tests\Fixtures\Responses;
use BrainShahriar\LlmGateway\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;

class StructuredGeneratorTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $schema = [
        'type' => 'object',
        'required' => ['summary', 'priority'],
        'properties' => [
            'summary' => ['type' => 'string'],
            'priority' => ['enum' => ['low', 'high']],
        ],
    ];

    #[Test]
    public function a_fenced_json_block_is_extracted_and_passes(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(Responses::openAi("```json\n{\"summary\": \"Late parcel\", \"priority\": \"high\"}\n```"))]);

        $response = Llm::raw('Classify this ticket.')->asJson($this->schema)->generate();

        $this->assertSame(['summary' => 'Late parcel', 'priority' => 'high'], $response->json());
        $this->assertSame(1, $response->metadata['structured_attempts']);
        Http::assertSent(fn (Request $request) => $request['messages'][0]['role'] === 'system'
            && str_contains($request['messages'][0]['content'], '"enum": [')
            && $request['response_format'] === ['type' => 'json_object']);
    }

    #[Test]
    public function a_wrong_enum_is_corrected_on_the_second_attempt(): void
    {
        Http::fake(['api.openai.com/*' => Http::sequence()
            ->push(Responses::openAi('{"summary": "Late parcel", "priority": "very high"}', in: 100, out: 20))
            ->push(Responses::openAi('{"summary": "Late parcel", "priority": "high"}', in: 150, out: 20)),
        ]);

        $response = Llm::raw('Classify this ticket.')->asJson($this->schema)->generate();

        $this->assertSame('high', $response->json()['priority']);
        $this->assertSame(2, $response->metadata['structured_attempts']);
        // Both attempts were paid for.
        $this->assertSame(250, $response->usage->inputTokens);

        // The mechanism: the SECOND request shows the model its own bad
        // output and the exact validation error.
        $second = Http::recorded()[1][0];
        $messages = $second['messages'];
        $this->assertSame(['role' => 'assistant', 'content' => '{"summary": "Late parcel", "priority": "very high"}'], $messages[count($messages) - 2]);
        $this->assertStringContainsString("/priority: expected one of [low, high], got 'very high'", end($messages)['content']);
    }

    #[Test]
    public function invalid_json_is_corrected_too(): void
    {
        Http::fake(['api.openai.com/*' => Http::sequence()
            ->push(Responses::openAi('{"summary": "x", "priority": "low",}'))
            ->push(Responses::openAi('{"summary": "x", "priority": "low"}')),
        ]);

        Llm::raw('x')->asJson($this->schema)->generate();

        $messages = Http::recorded()[1][0]['messages'];

        $this->assertStringContainsString('invalid JSON: Syntax error', end($messages)['content']);
    }

    #[Test]
    public function it_gives_up_after_max_attempts_with_the_raw_output(): void
    {
        Http::fake(['api.openai.com/*' => Http::sequence()
            ->push(Responses::openAi('{"priority": "urgent"}'))
            ->push(Responses::openAi('{"priority": "urgent"}'))
            ->push(Responses::openAi('{"priority": "URGENT!!"}')),
        ]);

        try {
            Llm::raw('x')->asJson($this->schema)->generate();
            $this->fail('Expected SchemaValidationException.');
        } catch (SchemaValidationException $e) {
            $this->assertSame('{"priority": "URGENT!!"}', $e->rawOutput);
            $this->assertSame(3, $e->attempts);
            $this->assertContains("/: missing required property 'summary'", $e->errors);
        }

        Http::assertSentCount(3);
    }

    #[Test]
    public function the_attempt_budget_is_configurable(): void
    {
        config(['llm.structured.max_attempts' => 1]);
        Http::fake(['api.openai.com/*' => Http::response(Responses::openAi('{}'))]);

        try {
            Llm::raw('x')->asJson($this->schema)->generate();
        } catch (SchemaValidationException) {
            // expected
        }

        Http::assertSentCount(1);
    }
}
