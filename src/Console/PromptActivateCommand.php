<?php

namespace BrainShahriar\LlmGateway\Console;

use BrainShahriar\LlmGateway\Exceptions\LlmException;
use BrainShahriar\LlmGateway\Models\Prompt;
use Illuminate\Console\Command;

/**
 * The rollback switch: make any existing version the live one.
 */
final class PromptActivateCommand extends Command
{
    protected $signature = 'llm:prompt:activate
        {key : The prompt key, e.g. support.reply}
        {version : The version number to make active}';

    protected $description = 'Make a prompt version the active one (also used to roll back)';

    public function handle(): int
    {
        $key = (string) $this->argument('key');
        $prompt = Prompt::findByKey($key);

        if ($prompt === null) {
            $this->components->error("No prompt with key [{$key}].");

            return self::FAILURE;
        }

        $previous = $prompt->active_version;

        try {
            $prompt->activate((int) $this->argument('version'));
        } catch (LlmException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Prompt [%s] is now on version %d (was %s).',
            $key,
            $prompt->active_version,
            $previous === null ? 'none' : (string) $previous,
        ));

        return self::SUCCESS;
    }
}
