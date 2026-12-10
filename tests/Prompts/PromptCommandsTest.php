<?php

namespace BrainShahriar\LlmGateway\Tests\Prompts;

use BrainShahriar\LlmGateway\Models\Prompt;
use BrainShahriar\LlmGateway\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;

class PromptCommandsTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->file = tempnam(sys_get_temp_dir(), 'prompt');
        file_put_contents($this->file, "Customer {{ customer }} says: {{ issue }}\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->file);

        parent::tearDown();
    }

    #[Test]
    public function create_makes_a_new_prompt_with_an_active_first_version(): void
    {
        $this->artisan('llm:prompt:create', [
            'key' => 'support.reply',
            '--from' => $this->file,
            '--system' => 'You are kind.',
            '--description' => 'Replies to tickets',
        ])
            ->expectsOutputToContain('version 1 created and active')
            ->expectsOutputToContain('Placeholders: customer, issue')
            ->assertSuccessful();

        $prompt = Prompt::findByKey('support.reply');
        $this->assertSame('Replies to tickets', $prompt?->description);
        $this->assertSame(1, $prompt?->active_version);
        $this->assertSame(['system' => 'You are kind.'], $prompt?->activeVersion()?->metadata);
    }

    #[Test]
    public function create_on_an_existing_prompt_adds_an_inactive_version(): void
    {
        $this->artisan('llm:prompt:create', ['key' => 'support.reply', '--from' => $this->file])->assertSuccessful();

        $this->artisan('llm:prompt:create', ['key' => 'support.reply', '--from' => $this->file])
            ->expectsOutputToContain('version 2 created. It is NOT active yet.')
            ->expectsOutputToContain('php artisan llm:prompt:activate support.reply 2')
            ->assertSuccessful();

        $this->assertSame(1, Prompt::findByKey('support.reply')?->active_version);
    }

    #[Test]
    public function the_activate_flag_activates_the_new_version(): void
    {
        $this->artisan('llm:prompt:create', ['key' => 'support.reply', '--from' => $this->file])->assertSuccessful();
        $this->artisan('llm:prompt:create', ['key' => 'support.reply', '--from' => $this->file, '--activate' => true])->assertSuccessful();

        $this->assertSame(2, Prompt::findByKey('support.reply')?->active_version);
    }

    #[Test]
    public function create_fails_for_an_unreadable_file(): void
    {
        $this->artisan('llm:prompt:create', ['key' => 'x', '--from' => '/nope/missing.txt'])
            ->expectsOutputToContain('Cannot read template file')
            ->assertFailed();

        $this->assertNull(Prompt::findByKey('x'));
    }

    #[Test]
    public function activate_rolls_back_to_an_earlier_version(): void
    {
        $this->artisan('llm:prompt:create', ['key' => 'support.reply', '--from' => $this->file])->assertSuccessful();
        $this->artisan('llm:prompt:create', ['key' => 'support.reply', '--from' => $this->file, '--activate' => true])->assertSuccessful();

        $this->artisan('llm:prompt:activate', ['key' => 'support.reply', 'version' => 1])
            ->expectsOutputToContain('now on version 1 (was 2)')
            ->assertSuccessful();
    }

    #[Test]
    public function activate_fails_for_a_missing_version(): void
    {
        $this->artisan('llm:prompt:create', ['key' => 'support.reply', '--from' => $this->file])->assertSuccessful();

        $this->artisan('llm:prompt:activate', ['key' => 'support.reply', 'version' => 9])
            ->expectsOutputToContain('has no version 9')
            ->assertFailed();
    }
}
