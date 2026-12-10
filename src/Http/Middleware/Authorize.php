<?php

namespace BrainShahriar\LlmGateway\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Guards the dashboard with the 'viewLlmDashboard' gate, the same way
 * Horizon and Telescope guard theirs. The gate denies everyone until the
 * installer defines it.
 */
final class Authorize
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! Gate::check('viewLlmDashboard', [$request->user()])) {
            throw new AccessDeniedHttpException('You are not allowed to view the LLM dashboard. Define the viewLlmDashboard gate.');
        }

        return $next($request);
    }
}
