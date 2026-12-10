<?php

namespace BrainShahriar\LlmGateway\Http\Controllers;

use BrainShahriar\LlmGateway\Models\LlmLog;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * One page of aggregates. Every number is computed by the database
 * (COUNT/SUM/AVG/GROUP BY); rows are never loaded into PHP to be added up.
 */
final class DashboardController
{
    public function index(ViewFactory $view): View
    {
        $since = Carbon::now()->subDays(30)->startOfDay();

        $totals = $this->logs()
            ->where('created_at', '>=', $since)
            ->selectRaw('COUNT(*) AS requests')
            ->selectRaw('COALESCE(SUM(CASE WHEN succeeded THEN 0 ELSE 1 END), 0) AS failed')
            ->selectRaw('COALESCE(SUM(input_tokens), 0) AS input_tokens')
            ->selectRaw('COALESCE(SUM(output_tokens), 0) AS output_tokens')
            ->selectRaw('SUM(cost_usd) AS cost_usd')
            ->selectRaw('AVG(duration_ms) AS avg_duration_ms')
            ->first();

        $daily = $this->logs()
            ->where('created_at', '>=', $since)
            ->selectRaw('DATE(created_at) AS day')
            ->selectRaw('COUNT(*) AS requests')
            ->selectRaw('SUM(cost_usd) AS cost_usd')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('day')
            ->get();

        $models = $this->logs()
            ->where('created_at', '>=', $since)
            ->select('provider', 'model')
            ->selectRaw('COUNT(*) AS requests')
            ->selectRaw('SUM(input_tokens) AS input_tokens')
            ->selectRaw('SUM(output_tokens) AS output_tokens')
            ->selectRaw('SUM(cost_usd) AS cost_usd')
            ->selectRaw('AVG(duration_ms) AS avg_duration_ms')
            ->groupBy('provider', 'model')
            ->orderByDesc('requests')
            ->get();

        $recent = $this->logs()
            ->select('id', 'provider', 'model', 'prompt_key', 'prompt_version', 'input_tokens', 'output_tokens', 'cost_usd', 'duration_ms', 'succeeded', 'error_class', 'created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return $view->make('llm::dashboard', [
            'totals' => $totals,
            'daily' => $daily,
            'maxDaily' => max(1, (int) $daily->max('requests')),
            'models' => $models,
            'recent' => $recent,
        ]);
    }

    private function logs(): Builder
    {
        $model = new LlmLog;

        return $model->getConnection()->table($model->getTable());
    }
}
