<?php

namespace BrainShahriar\LlmGateway\Console;

use BrainShahriar\LlmGateway\Models\Prompt;
use BrainShahriar\LlmGateway\PromptRenderer;
use Illuminate\Console\Command;

final class PromptCreateCommand extends Command
{
    protected $signature = 'llm:prompt:create
        {key : The prompt key, e.g. support.reply}
        {--from= : Read the template from this file (default: standard input)}
        {--system= : A system prompt stored with this version; may use the same {{ placeholders }}}
        {--description= : A short description, used when the prompt is new}
        {--activate : Activate the new version (a brand-new prompt is always activated)}';

    protected $description = 'Create a prompt, or add the next version to an existing one';

    public function handle(): int
    {
        $template = $this->readTemplate();

        if ($template === null) {
            return self::FAILURE;
        }

        $key = (string) $this->argument('key');
        $system = $this->option('system');
        $description = $this->option('description');

        $prompt = Prompt::findByKey($key);
        $isNew = $prompt === null;

        $prompt ??= Prompt::query()->create([
            'key' => $key,
            'description' => is_string($description) ? $description : null,
        ]);

        $version = $prompt->newVersion($template, is_string($system) && $system !== '' ? ['system' => $system] : []);

        // The first version of a new prompt is activated, or the prompt would
        // be unusable. Later versions are not: test them, then activate.
        if ($isNew || $this->option('activate')) {
            $prompt->activate($version->version);
            $this->components->info("Prompt [{$key}] version {$version->version} created and active.");
        } else {
            $this->components->info("Prompt [{$key}] version {$version->version} created. It is NOT active yet.");
            $this->line("  Activate it with: php artisan llm:prompt:activate {$key} {$version->version}");
        }

        $placeholders = array_unique((new PromptRenderer)->placeholders($template.' '.(is_string($system) ? $system : '')));

        if ($placeholders !== []) {
            $this->line('  Placeholders: '.implode(', ', $placeholders));
        }

        return self::SUCCESS;
    }

    private function readTemplate(): ?string
    {
        $from = $this->option('from');

        if (is_string($from) && $from !== '') {
            if (! is_file($from) || ! is_readable($from)) {
                $this->components->error("Cannot read template file [{$from}].");

                return null;
            }

            $template = (string) file_get_contents($from);
        } elseif (stream_isatty(STDIN)) {
            // Without this check the command would sit waiting for input.
            $this->components->error('No template given. Use --from=path/to/template.txt or pipe it in: cat template.txt | php artisan llm:prompt:create '.$this->argument('key'));

            return null;
        } else {
            $template = (string) stream_get_contents(STDIN);
        }

        if (trim($template) === '') {
            $this->components->error('The template is empty.');

            return null;
        }

        return $template;
    }
}
