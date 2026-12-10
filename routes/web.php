<?php

use BrainShahriar\LlmGateway\Http\Controllers\DashboardController;
use BrainShahriar\LlmGateway\Http\Middleware\Authorize;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;

// Loaded only when config('llm.dashboard.enabled') is true.
Route::group([
    'prefix' => Config::get('llm.dashboard.path', 'llm'),
    'middleware' => array_merge((array) Config::get('llm.dashboard.middleware', ['web']), [Authorize::class]),
], function () {
    Route::get('/', [DashboardController::class, 'index'])->name('llm.dashboard');
});
