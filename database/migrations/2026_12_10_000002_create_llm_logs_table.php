<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Config::get('llm.table_prefix', 'llm_').'logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->string('model');
            $table->string('prompt_key')->nullable();
            $table->unsignedInteger('prompt_version')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            // Computed and stored at write time, so history never changes
            // when a vendor changes its prices. Null = model has no price.
            $table->decimal('cost_usd', 12, 6)->nullable();
            $table->unsignedInteger('duration_ms');
            $table->boolean('succeeded');
            $table->string('error_class')->nullable();
            $table->text('error_message')->nullable();
            // Only filled when the installer opts in (store_prompts / store_responses).
            $table->longText('prompt_body')->nullable();
            $table->longText('response_body')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('created_at');
            $table->index(['provider', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Config::get('llm.table_prefix', 'llm_').'logs');
    }
};
