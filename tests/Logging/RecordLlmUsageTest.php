<?php

namespace BrainShahriar\LlmGateway\Tests\Logging;

use BrainShahriar\LlmGateway\Exceptions\ProviderException;
use BrainShahriar\LlmGateway\Facades\Llm;
use BrainShahriar\LlmGateway\Models\LlmLog;
use BrainShahriar\LlmGateway\Models\Prompt;
use BrainShahriar\LlmGateway\Tests\Fixtures\Responses;
use BrainShahriar\LlmGateway\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

class RecordLlmUsageTest extends TestCase
{
    use RefreshDatabase;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('llm.logging.enabled', true);
    }

    #[Test]
    public function a_successful_call_writes_a_row_with_the_right_tokens(): void
    {
        $prompt = Prompt::query()->create(['key' => 'support.reply']);
        $prompt->newVersion('Help {{ name }}');
        $prompt->activate(1);
        Http::fake(['api.openai.com/*' => Http::response(Responses::openAi('Sure!', model: 'gpt-test-2026-01-15', in: 120, out: 30))]);

        Llm::prompt('support.reply')->with(['name' => 'Sam'])->meta(['ticket_id' => 7])->generate();

        $log = LlmLog::query()->sole();
        $this->assertSame('openai', $log->provider);
        $this->assertSame('gpt-test-2026-01-15', $log->model);
        $this->assertSame('support.reply', $log->prompt_key);
        $this->assertSame(1, $log->prompt_version);
        $this->assertSame(120, $log->input_tokens);
        $this->assertSame(30, $log->output_tokens);
        $this->assertTrue($log->succeeded);
        $this->assertSame(['ticket_id' => 7], $log->metadata);
        $this->assertGreaterThanOrEqual(0, $log->duration_ms);
    }

    #[Test]
    public function an_unpriced_model_is_logged_with_a_null_cost_not_zero(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(Responses::openAi('ok'))]);

        Llm::raw('x')->generate();

        $this->assertNull(LlmLog::query()->sole()->cost_usd);
    }

    #[Test]
    public function a_priced_model_is_logged_with_its_cost_including_dated_snapshots(): void
    {
        config(['llm.prices' => ['gpt-test' => ['input' => 1.00, 'output' => 2.00]]]);
        Http::fake(['api.openai.com/*' => Http::response(Responses::openAi('ok', model: 'gpt-test-2026-01-15', in: 1000, out: 500))]);

        $response = Llm::raw('x')->generate();

        // (1000 x $1 + 500 x $2) per million tokens
        $this->assertSame(0.002, $response->costUsd);
        $this->assertSame(0.002, LlmLog::query()->sole()->cost_usd);
    }

    #[Test]
    public function prompt_and_response_bodies_are_not_stored_by_default(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(Responses::openAi('private answer'))]);

        Llm::raw('my email is sam@example.com')->generate();

        $log = LlmLog::query()->sole();
        $this->assertNull($log->prompt_body);
        $this->assertNull($log->response_body);
    }

    #[Test]
    public function bodies_are_stored_when_the_installer_opts_in(): void
    {
        config(['llm.logging.store_prompts' => true, 'llm.logging.store_responses' => true]);
        Http::fake(['api.openai.com/*' => Http::response(Responses::openAi('private answer'))]);

        Llm::raw('my question')->system('Be brief.')->generate();

        $log = LlmLog::query()->sole();
        $this->assertSame("[system]\nBe brief.\n\n[user]\nmy question", $log->prompt_body);
        $this->assertSame('private answer', $log->response_body);
    }

    #[Test]
    public function a_failure_writes_a_failed_row_with_the_error_class(): void
    {
        config(['llm.retry.times' => 1]);
        Http::fake(['api.openai.com/*' => Http::response(Responses::error('Incorrect API key'), 401)]);

        try {
            Llm::raw('x')->generate();
        } catch (ProviderException) {
            // expected
        }

        $log = LlmLog::query()->sole();
        $this->assertFalse($log->succeeded);
        $this->assertSame(ProviderException::class, $log->error_class);
        $this->assertStringContainsString('Incorrect API key', (string) $log->error_message);
        $this->assertSame('gpt-test', $log->model);
        $this->assertNull($log->cost_usd);
    }

    #[Test]
    public function a_fallback_is_attributed_to_the_provider_that_answered(): void
    {
        config(['llm.fallback' => 'gemini', 'llm.retry.times' => 1]);
        Http::fake([
            'api.openai.com/*' => Http::response(Responses::error('down'), 503),
            'generativelanguage.googleapis.com/*' => Http::response(Responses::gemini('from gemini')),
        ]);

        Llm::raw('x')->generate();

        $log = LlmLog::query()->sole();
        $this->assertSame('gemini', $log->provider);
        $this->assertSame('gemini-test-001', $log->model);
        $this->assertSame('openai', $log->metadata['fell_back_from'] ?? null);
    }

    #[Test]
    public function a_logging_failure_never_breaks_the_call(): void
    {
        Schema::drop('llm_logs');
        Http::fake(['api.openai.com/*' => Http::response(Responses::openAi('still works'))]);

        $this->assertSame('still works', Llm::raw('x')->generate()->content);
    }
}
