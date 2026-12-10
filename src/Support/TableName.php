<?php

namespace BrainShahriar\LlmGateway\Support;

use Illuminate\Support\Facades\Config;

/**
 * Table names start with config('llm.table_prefix') so installers can avoid
 * collisions with their own tables.
 */
final class TableName
{
    public static function for(string $table): string
    {
        $prefix = Config::get('llm.table_prefix', 'llm_');

        return (is_string($prefix) ? $prefix : 'llm_').$table;
    }
}
