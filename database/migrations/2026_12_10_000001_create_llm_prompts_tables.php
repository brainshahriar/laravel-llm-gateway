<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = Config::get('llm.table_prefix', 'llm_');

        // The identity of a prompt: its key and which version is live.
        Schema::create($prefix.'prompts', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('description')->nullable();
            $table->unsignedInteger('active_version')->nullable();
            $table->timestamps();
        });

        // The content. Versions are immutable: never edited, only added.
        Schema::create($prefix.'prompt_versions', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->foreignId('prompt_id')->constrained($prefix.'prompts')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->text('template');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['prompt_id', 'version']);
        });
    }

    public function down(): void
    {
        $prefix = Config::get('llm.table_prefix', 'llm_');

        Schema::dropIfExists($prefix.'prompt_versions');
        Schema::dropIfExists($prefix.'prompts');
    }
};
