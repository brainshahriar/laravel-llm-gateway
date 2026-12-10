<?php

namespace BrainShahriar\LlmGateway\Models;

use BrainShahriar\LlmGateway\Exceptions\LlmException;
use BrainShahriar\LlmGateway\Support\TableName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A prompt's identity. Its content lives in immutable PromptVersions, and
 * active_version is the rollback switch: when v3 misbehaves at 2am, activate
 * v2 - no deploy needed.
 *
 * @property int $id
 * @property string $key
 * @property string|null $description
 * @property int|null $active_version
 */
class Prompt extends Model
{
    protected $guarded = [];

    public function getTable(): string
    {
        return TableName::for('prompts');
    }

    public static function findByKey(string $key): ?self
    {
        return static::query()->where('key', $key)->first();
    }

    /**
     * @return HasMany<PromptVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(PromptVersion::class, 'prompt_id');
    }

    public function activeVersion(): ?PromptVersion
    {
        if ($this->active_version === null) {
            return null;
        }

        return $this->versions()->where('version', $this->active_version)->first();
    }

    /**
     * Add the next version. It is NOT activated: write it, test it against
     * your examples, then activate() it. Auto-activating on create is how an
     * untested prompt reaches production.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function newVersion(string $template, array $metadata = []): PromptVersion
    {
        // The unique (prompt_id, version) index stops two simultaneous calls
        // from both creating the same number: one fails loudly instead.
        $next = ((int) $this->versions()->max('version')) + 1;

        return $this->versions()->create([
            'version' => $next,
            'template' => $template,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }

    public function activate(int $version): void
    {
        if (! $this->versions()->where('version', $version)->exists()) {
            throw new LlmException("Prompt [{$this->key}] has no version {$version}.");
        }

        $this->active_version = $version;
        $this->save();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['active_version' => 'integer'];
    }
}
