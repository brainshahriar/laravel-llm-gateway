<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>LLM Gateway</title>
    <style>
        :root {
            --bg: #f6f7f9; --card: #ffffff; --text: #1d2330; --muted: #6b7385;
            --line: #e4e7ec; --accent: #3b5bdb; --ok: #2b8a3e; --bad: #c92a2a;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #14161b; --card: #1c1f26; --text: #e6e8ee; --muted: #98a0b3;
                --line: #2c313b; --accent: #7c93f0; --ok: #69db7c; --bad: #ff8787;
            }
        }
        * { box-sizing: border-box; }
        body { margin: 0; font: 14px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: var(--bg); color: var(--text); }
        main { max-width: 1100px; margin: 0 auto; padding: 32px 20px 48px; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        h2 { font-size: 15px; margin: 0 0 12px; }
        .sub { color: var(--muted); margin: 0 0 24px; }
        .tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin-bottom: 24px; }
        .tile, .card { background: var(--card); border: 1px solid var(--line); border-radius: 8px; }
        .tile { padding: 14px 16px; }
        .tile .label { color: var(--muted); font-size: 12px; }
        .tile .value { font-size: 22px; font-weight: 600; font-variant-numeric: tabular-nums; }
        .card { padding: 16px; margin-bottom: 24px; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
        th, td { text-align: left; padding: 7px 10px; border-bottom: 1px solid var(--line); white-space: nowrap; }
        th { color: var(--muted); font-weight: 500; font-size: 12px; }
        td.num, th.num { text-align: right; }
        tr:last-child td { border-bottom: 0; }
        .bar-row { display: grid; grid-template-columns: 96px 1fr 120px; align-items: center; gap: 10px; padding: 3px 0; }
        .bar { height: 14px; background: var(--accent); border-radius: 3px; min-width: 2px; }
        .muted { color: var(--muted); }
        .ok { color: var(--ok); }
        .bad { color: var(--bad); }
        .empty { color: var(--muted); padding: 8px 0; }
    </style>
</head>
<body>
<main>
    @php
        $money = fn ($value) => $value === null ? '—' : '$'.number_format((float) $value, 4);
        $int = fn ($value) => number_format((int) $value);
    @endphp

    <h1>LLM Gateway</h1>
    <p class="sub">Last 30 days. Costs are stored when each call is made; "—" means the model has no price in config('llm.prices').</p>

    <section class="tiles">
        <div class="tile"><div class="label">Requests</div><div class="value">{{ $int($totals->requests ?? 0) }}</div></div>
        <div class="tile"><div class="label">Failed</div><div class="value {{ ($totals->failed ?? 0) > 0 ? 'bad' : '' }}">{{ $int($totals->failed ?? 0) }}</div></div>
        <div class="tile"><div class="label">Input tokens</div><div class="value">{{ $int($totals->input_tokens ?? 0) }}</div></div>
        <div class="tile"><div class="label">Output tokens</div><div class="value">{{ $int($totals->output_tokens ?? 0) }}</div></div>
        <div class="tile"><div class="label">Total cost</div><div class="value">{{ $money($totals->cost_usd ?? null) }}</div></div>
        <div class="tile"><div class="label">Avg duration</div><div class="value">{{ $int($totals->avg_duration_ms ?? 0) }} ms</div></div>
    </section>

    <section class="card">
        <h2>Requests per day</h2>
        @forelse ($daily as $day)
            <div class="bar-row">
                <span class="muted">{{ $day->day }}</span>
                <div class="bar" style="width: {{ round(($day->requests / $maxDaily) * 100, 1) }}%"></div>
                <span>{{ $int($day->requests) }} · {{ $money($day->cost_usd) }}</span>
            </div>
        @empty
            <p class="empty">No requests in the last 30 days.</p>
        @endforelse
    </section>

    <section class="card">
        <h2>By model</h2>
        @if ($models->isEmpty())
            <p class="empty">No data yet.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Provider</th><th>Model</th><th class="num">Requests</th><th class="num">Input</th>
                    <th class="num">Output</th><th class="num">Cost</th><th class="num">Avg ms</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($models as $row)
                    <tr>
                        <td>{{ $row->provider }}</td>
                        <td>{{ $row->model }}</td>
                        <td class="num">{{ $int($row->requests) }}</td>
                        <td class="num">{{ $int($row->input_tokens) }}</td>
                        <td class="num">{{ $int($row->output_tokens) }}</td>
                        <td class="num">{{ $money($row->cost_usd) }}</td>
                        <td class="num">{{ $int($row->avg_duration_ms) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="card">
        <h2>Recent requests</h2>
        @if ($recent->isEmpty())
            <p class="empty">No requests logged yet.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>When</th><th>Status</th><th>Provider</th><th>Model</th><th>Prompt</th>
                    <th class="num">Tokens in/out</th><th class="num">Cost</th><th class="num">ms</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($recent as $row)
                    <tr>
                        <td class="muted">{{ $row->created_at }}</td>
                        <td>
                            @if ($row->succeeded)
                                <span class="ok">ok</span>
                            @else
                                <span class="bad" title="{{ $row->error_class }}">{{ class_basename((string) $row->error_class) ?: 'failed' }}</span>
                            @endif
                        </td>
                        <td>{{ $row->provider }}</td>
                        <td>{{ $row->model }}</td>
                        <td>{{ $row->prompt_key ? $row->prompt_key.' v'.$row->prompt_version : '—' }}</td>
                        <td class="num">{{ $int($row->input_tokens) }} / {{ $int($row->output_tokens) }}</td>
                        <td class="num">{{ $money($row->cost_usd) }}</td>
                        <td class="num">{{ $int($row->duration_ms) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>
</main>
</body>
</html>
