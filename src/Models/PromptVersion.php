<?php

namespace BrainShahriar\LlmGateway\Models;

use BrainShahriar\LlmGateway\Support\TableName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One immutable version of a prompt. Never edit a version: create the next.
 *
 * @property int $id
 * @property int $prompt_id
 * @property int $version
 * @property string $template
 * @property array<string, mixed>|null $metadata e.g. ['system' => '...']
 */
class PromptVersion extends Model
{
    protected $guarded = [];

    public function getTable(): string
    {
        return TableName::for('prompt_versions');
    }

    /**
     * @return BelongsTo<Prompt, $this>
     */
    public function prompt(): BelongsTo
    {
        return $this->belongsTo(Prompt::class, 'prompt_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'metadata' => 'array',
        ];
    }
}
