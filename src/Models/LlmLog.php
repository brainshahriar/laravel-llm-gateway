<?php

namespace BrainShahriar\LlmGateway\Models;

use BrainShahriar\LlmGateway\Support\TableName;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per LLM call, written by the RecordLlmUsage listener.
 *
 * @property int $id
 * @property string $provider
 * @property string $model
 * @property string|null $prompt_key
 * @property int|null $prompt_version
 * @property int $input_tokens
 * @property int $output_tokens
 * @property float|null $cost_usd
 * @property int $duration_ms
 * @property bool $succeeded
 * @property string|null $error_class
 * @property string|null $error_message
 * @property string|null $prompt_body
 * @property string|null $response_body
 * @property array<string, mixed>|null $metadata
 */
class LlmLog extends Model
{
    protected $guarded = [];

    public function getTable(): string
    {
        return TableName::for('logs');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prompt_version' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cost_usd' => 'float',
            'duration_ms' => 'integer',
            'succeeded' => 'boolean',
            'metadata' => 'array',
        ];
    }
}
