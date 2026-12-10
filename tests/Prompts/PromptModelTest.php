<?php

namespace BrainShahriar\LlmGateway\Tests\Prompts;

use BrainShahriar\LlmGateway\Exceptions\LlmException;
use BrainShahriar\LlmGateway\Models\Prompt;
use BrainShahriar\LlmGateway\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;

class PromptModelTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function new_version_increments_the_version_number(): void
    {
        $prompt = Prompt::query()->create(['key' => 'support.reply']);

        $this->assertSame(1, $prompt->newVersion('v1')->version);
        $this->assertSame(2, $prompt->newVersion('v2')->version);
        $this->assertSame(3, $prompt->newVersion('v3', ['system' => 'Be kind.'])->version);
        $this->assertSame(['system' => 'Be kind.'], $prompt->versions()->where('version', 3)->first()?->metadata);
    }

    #[Test]
    public function new_version_does_not_change_the_active_version(): void
    {
        $prompt = Prompt::query()->create(['key' => 'support.reply']);
        $prompt->newVersion('v1');
        $prompt->activate(1);

        $prompt->newVersion('v2');

        $this->assertSame(1, $prompt->fresh()?->active_version);
        $this->assertSame('v1', $prompt->activeVersion()?->template);
    }

    #[Test]
    public function activate_switches_the_active_version_for_rollback(): void
    {
        $prompt = Prompt::query()->create(['key' => 'support.reply']);
        $prompt->newVersion('v1');
        $prompt->newVersion('v2');

        $prompt->activate(2);
        $this->assertSame('v2', $prompt->activeVersion()?->template);

        $prompt->activate(1);
        $this->assertSame('v1', $prompt->fresh()?->activeVersion()?->template);
    }

    #[Test]
    public function activate_throws_for_a_version_that_does_not_exist(): void
    {
        $prompt = Prompt::query()->create(['key' => 'support.reply']);
        $prompt->newVersion('v1');

        $this->expectException(LlmException::class);
        $this->expectExceptionMessage('Prompt [support.reply] has no version 7.');

        $prompt->activate(7);
    }

    #[Test]
    public function a_prompt_with_no_active_version_returns_null(): void
    {
        $prompt = Prompt::query()->create(['key' => 'draft']);
        $prompt->newVersion('v1');

        $this->assertNull($prompt->activeVersion());
    }

    #[Test]
    public function table_names_use_the_configured_prefix(): void
    {
        config(['llm.table_prefix' => 'acme_']);

        $this->assertSame('acme_prompts', (new Prompt)->getTable());
    }
}
