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
    | Exponential backoff with jitter for temporary failures (429, 408, 5xx).
    | Set 'times' to 0 to turn retries off.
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
    | After 'failures' consecutive failures, stop calling the provider for
    | 'cooldown_seconds' and fail fast (or use the fallback provider).
    |
    */

    'circuit_breaker' => [
        'enabled' => true,
        'failures' => 5,
        'cooldown_seconds' => 60,
    ],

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
    | Filled in later (cost logging).
    |
    */

    'prices' => [],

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
        'enabled' => false,
        'path' => 'llm',
        'middleware' => ['web'],
    ],

];
