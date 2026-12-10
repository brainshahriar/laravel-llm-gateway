<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default provider
    |--------------------------------------------------------------------------
    |
    | The provider used when a call does not pick one with ->using().
    | Must be a key of the 'providers' array below.
    |
    */

    'default' => env('LLM_PROVIDER', 'openai'),

    /*
    |--------------------------------------------------------------------------
    | Fallback provider
    |--------------------------------------------------------------------------
    |
    | Used when the default provider is down or its circuit breaker is open.
    | null means no fallback: the error is thrown to your code instead.
    |
    */

    'fallback' => env('LLM_FALLBACK'),

    /*
    |--------------------------------------------------------------------------
    | Providers
    |--------------------------------------------------------------------------
    |
    | Set each model from the provider's current model list. Model names
    | are retired often, so do not rely on an old name from a tutorial.
    |
    */

    'providers' => [

        'openai' => [
            'driver' => 'openai',
            'key' => env('OPENAI_API_KEY'),
            'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
            'model' => env('OPENAI_MODEL'),
            'timeout' => 30,
        ],

        'gemini' => [
            'driver' => 'gemini',
            'key' => env('GEMINI_API_KEY'),
            'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
            'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
            'timeout' => 30,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Retries
    |--------------------------------------------------------------------------
    |
    | Exponential backoff with jitter for temporary failures (network errors,
    | 408, 429, 5xx). 'times' is the maximum number of attempts per call,
    | including the first; 0 or 1 turns retries off. A Retry-After header is
    | honoured, unless it is longer than 'max_delay_ms' - then the error is
    | thrown at once instead of blocking the request.
    |
    */

    'retry' => [
        'times' => 3,
        'base_delay_ms' => 500,
        'max_delay_ms' => 8000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Circuit breaker
    |--------------------------------------------------------------------------
    |
    | After 'failures' failures within 'cooldown_seconds', stop calling the
    | provider for 'cooldown_seconds' and fail fast (or use the fallback).
    | State is kept in the cache so every web and queue worker shares it:
    | 'store' is a cache store name from config/cache.php (null = default).
    |
    */

    'circuit_breaker' => [
        'enabled' => true,
        'failures' => 5,
        'cooldown_seconds' => 60,
        'store' => env('LLM_CIRCUIT_STORE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Structured output
    |--------------------------------------------------------------------------
    |
    | How many times ->asJson() asks the model to fix output that does not
    | match the schema. Separate from 'retry', which handles network errors.
    |
    */

    'structured' => [
        'max_attempts' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    |
    | Used by ->queue(). null means your app's default connection and queue.
    |
    */

    'queue' => [
        'connection' => env('LLM_QUEUE_CONNECTION'),
        'name' => env('LLM_QUEUE'),
        'retry_until_minutes' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Database tables
    |--------------------------------------------------------------------------
    |
    | Prefix for this package's tables (llm_prompts, llm_prompt_versions,
    | llm_logs). Change it before running the migrations if it collides.
    |
    */

    'table_prefix' => 'llm_',

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    */

    'logging' => [
        'enabled' => true,

        // Off by default: prompts routinely contain customer PII (names,
        // emails, order details). Storing them is a privacy and GDPR
        // decision the installer must make deliberately, so they opt in.
        'store_prompts' => false,

        'store_responses' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Prices
    |--------------------------------------------------------------------------
    |
    | Used to compute cost_usd for each logged call. A model with no entry is
    | logged with cost_usd = null, never 0. A dated snapshot name such as
    | "some-model-2026-01-15" matches the entry "some-model".
    |
    */

    'prices' => [
        // Prices in USD per 1,000,000 tokens. Copy current values from your provider's
        // pricing page - these change often and a stale value makes the dashboard lie.
        // 'some-model' => ['input' => 0.00, 'output' => 0.00],
    ],

    /*
    |--------------------------------------------------------------------------
    | Dashboard
    |--------------------------------------------------------------------------
    |
    | Disabled by default. When enabled, access is still denied until you
    | define the 'viewLlmDashboard' gate in your app.
    |
    */

    'dashboard' => [
        'enabled' => env('LLM_DASHBOARD_ENABLED', false),
        'path' => env('LLM_DASHBOARD_PATH', 'llm'),
        'middleware' => ['web'],
    ],

];
