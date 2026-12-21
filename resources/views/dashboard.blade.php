<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>DB Monitor · {{ config('app.name') }}</title>
    <style>
        :root {
            --bg: #f7f7f8; --panel: #ffffff; --border: #e4e4e7; --text: #18181b; --muted: #71717a;
            --code-bg: #f4f4f5; --accent: #4f46e5; --accent-soft: #eef2ff;
            --warning: #d97706; --warning-soft: #fef3c7; --critical: #dc2626; --critical-soft: #fee2e2;
            --ok: #16a34a; --ok-soft: #dcfce7;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #0b0b0e; --panel: #151519; --border: #27272a; --text: #f4f4f5; --muted: #a1a1aa;
                --code-bg: #1d1d22; --accent: #818cf8; --accent-soft: #1e1b4b;
                --warning: #fbbf24; --warning-soft: #3a2a07; --critical: #f87171; --critical-soft: #3b1111;
                --ok: #4ade80; --ok-soft: #0f2e1a;
            }
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 14px/1.5 ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        a { color: inherit; text-decoration: none; }
        code, pre, .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12.5px; }
        .wrap { max-width: 1120px; margin: 0 auto; padding: 24px 16px 64px; }
        header { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 24px; }
        .brand { display: flex; align-items: center; gap: 10px; font-weight: 650; font-size: 17px; }
        .brand svg { color: var(--accent); }
        .brand small { color: var(--muted); font-weight: 400; font-size: 13px; }
        .seg { display: inline-flex; background: var(--panel); border: 1px solid var(--border); border-radius: 8px; padding: 2px; }
        .seg a { padding: 5px 12px; border-radius: 6px; color: var(--muted); font-size: 13px; }
        .seg a.on { background: var(--accent-soft); color: var(--accent); font-weight: 600; }
        .tiles { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 16px; }
        .tile, .panel { background: var(--panel); border: 1px solid var(--border); border-radius: 10px; }
        .tile { padding: 14px 16px; }
        .tile .label { color: var(--muted); font-size: 12.5px; }
        .tile .value { font-size: 24px; font-weight: 650; font-variant-numeric: tabular-nums; margin-top: 2px; }
        .tile .sub { font-size: 12.5px; color: var(--muted); }
        .tile .sub.bad { color: var(--critical); }
        .panel { margin-bottom: 16px; }
        .panel-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding: 12px 16px; border-bottom: 1px solid var(--border); }
        .panel-head h2 { font-size: 14px; margin: 0; font-weight: 650; }
        .chart { padding: 12px 16px 8px; }
        .chart svg { display: block; width: 100%; height: 72px; }
        .chart .axis { display: flex; justify-content: space-between; color: var(--muted); font-size: 11.5px; margin-top: 4px; }
        .legend { display: flex; gap: 14px; color: var(--muted); font-size: 12px; }
        .legend i { display: inline-block; width: 8px; height: 8px; border-radius: 2px; margin-right: 5px; }
        .chips { display: flex; gap: 6px; flex-wrap: wrap; }
        .chip { padding: 3px 10px; border: 1px solid var(--border); border-radius: 999px; font-size: 12.5px; color: var(--muted); background: var(--panel); }
        .chip.on { border-color: var(--accent); color: var(--accent); background: var(--accent-soft); }
        details.issue { border-bottom: 1px solid var(--border); }
        details.issue:last-child { border-bottom: 0; }
        details.issue summary { list-style: none; cursor: pointer; display: grid; grid-template-columns: 10px 1fr auto; gap: 12px; align-items: start; padding: 12px 16px; }
        details.issue summary::-webkit-details-marker { display: none; }
        details.issue summary:hover { background: var(--code-bg); }
        .dot { width: 10px; height: 10px; border-radius: 50%; margin-top: 5px; background: var(--warning); }
        .dot.critical { background: var(--critical); }
        .msg { font-weight: 550; overflow-wrap: anywhere; }
        .meta { color: var(--muted); font-size: 12.5px; display: flex; gap: 10px; flex-wrap: wrap; margin-top: 2px; }
        .badge { display: inline-block; padding: 0 7px; border-radius: 4px; font-size: 11.5px; font-weight: 600; background: var(--accent-soft); color: var(--accent); }
        .count { text-align: right; white-space: nowrap; }
        .count b { font-variant-numeric: tabular-nums; }
        .count small { display: block; color: var(--muted); font-size: 12px; }
        .body { padding: 0 16px 16px 38px; display: grid; gap: 12px; }
        .block h3 { margin: 0 0 6px; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); font-weight: 600; display: flex; align-items: center; gap: 8px; }
        pre { margin: 0; padding: 10px 12px; background: var(--code-bg); border: 1px solid var(--border); border-radius: 8px; overflow-x: auto; white-space: pre-wrap; overflow-wrap: anywhere; }
        pre.fix { border-left: 3px solid var(--ok); }
        .copy { border: 1px solid var(--border); background: var(--panel); color: var(--muted); border-radius: 5px; font-size: 11px; padding: 1px 7px; cursor: pointer; text-transform: none; letter-spacing: 0; }
        .copy:hover { color: var(--text); }
        .flags { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 6px; }
        .flag { font-size: 12px; padding: 1px 8px; border-radius: 4px; background: var(--critical-soft); color: var(--critical); }
        .flag.good { background: var(--ok-soft); color: var(--ok); }
        .flag.warn { background: var(--warning-soft); color: var(--warning); }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 9px 16px; border-bottom: 1px solid var(--border); }
        th { color: var(--muted); font-weight: 500; font-size: 12.5px; }
        td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; }
        tr:last-child td { border-bottom: 0; }
        .table-scroll { overflow-x: auto; }
        .empty { padding: 40px 16px; text-align: center; color: var(--muted); }
        .empty strong { display: block; color: var(--text); font-size: 15px; margin-bottom: 4px; }
        footer { color: var(--muted); font-size: 12px; text-align: center; margin-top: 24px; }
        @media (max-width: 720px) {
            .tiles { grid-template-columns: repeat(2, 1fr); }
            details.issue summary { grid-template-columns: 10px 1fr; }
            .count { grid-column: 2; text-align: left; }
            .count small { display: inline; margin-left: 6px; }
            .body { padding-left: 16px; }
        }
    </style>
</head>
<body>
<div class="wrap">
    <header>
        <div class="brand">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.66 3.58 3 8 3s8-1.34 8-3V5"/><path d="M4 11v6c0 1.66 3.58 3 8 3 1.1 0 2.15-.08 3.1-.24"/><path d="M18 15l-2 3h4l-2 3"/></svg>
            DB Monitor <small>{{ config('app.name') }}</small>
        </div>
        @unless ($missingTables)
            <nav class="seg" aria-label="Time window">
                @foreach ($windows as $h => $label)
                    <a href="{{ request()->fullUrlWithQuery(['hours' => $h]) }}" class="{{ $hours === $h ? 'on' : '' }}">{{ $h === 1 ? '1h' : ($h === 24 ? '24h' : '7d') }}</a>
                @endforeach
            </nav>
        @endunless
    </header>

    @if ($missingTables)
        <div class="panel"><div class="empty">
            <strong>DB Monitor's tables don't exist yet</strong>
            Publish and run the migrations:<br><br>
            <code>php artisan vendor:publish --tag=db-monitor-migrations &amp;&amp; php artisan migrate</code>
        </div></div>
    @else
        <section class="tiles">
            <div class="tile">
                <div class="label">Open issues</div>
                <div class="value">{{ number_format($stats['issues']) }}</div>
                <div class="sub {{ $stats['critical'] ? 'bad' : '' }}">{{ $stats['critical'] }} critical</div>
            </div>
            <div class="tile">
                <div class="label">Requests monitored</div>
                <div class="value">{{ number_format($stats['requests']) }}</div>
                <div class="sub">{{ $windows[$hours] }}</div>
            </div>
            <div class="tile">
                <div class="label">Queries logged</div>
                <div class="value">{{ number_format($stats['queries']) }}</div>
                <div class="sub">{{ $stats['requests'] ? round($stats['queries'] / $stats['requests'], 1) : 0 }} per request</div>
            </div>
            <div class="tile">
                <div class="label">Slowest query</div>
                <div class="value">{{ number_format($stats['slowest_ms']) }}<small style="font-size:14px;color:var(--muted)"> ms</small></div>
                <div class="sub">threshold {{ config('db-monitor.slow_query_threshold_ms', 500) }} ms</div>
            </div>
        </section>

        @php
            $max = max(1, ...array_map(fn ($b) => $b['warning'] + $b['critical'], $timeline));
            $n = count($timeline);
        @endphp
        <section class="panel">
            <div class="panel-head">
                <h2>Findings over time</h2>
                <div class="legend"><span><i style="background:var(--critical)"></i>Critical</span><span><i style="background:var(--warning)"></i>Warning</span></div>
            </div>
            <div class="chart">
                <svg viewBox="0 0 {{ $n * 10 }} 72" preserveAspectRatio="none" role="img" aria-label="Findings per time bucket">
                    @foreach ($timeline as $i => $b)
                        @php
                            $hc = $b['critical'] / $max * 68;
                            $hw = $b['warning'] / $max * 68;
                        @endphp
                        <g>
                            <title>{{ $b['label'] }} — {{ $b['critical'] }} critical, {{ $b['warning'] }} warning</title>
                            <rect x="{{ $i * 10 + 1 }}" y="0" width="8" height="72" fill="transparent"/>
                            @if ($hw > 0)<rect x="{{ $i * 10 + 1 }}" y="{{ 72 - $hw }}" width="8" height="{{ $hw }}" rx="1.5" fill="var(--warning)"/>@endif
                            @if ($hc > 0)<rect x="{{ $i * 10 + 1 }}" y="{{ 72 - $hw - $hc }}" width="8" height="{{ $hc }}" rx="1.5" fill="var(--critical)"/>@endif
                            @if ($hw + $hc == 0)<rect x="{{ $i * 10 + 1 }}" y="70" width="8" height="2" rx="1" fill="var(--border)"/>@endif
                        </g>
                    @endforeach
                </svg>
                <div class="axis"><span>{{ $timeline[0]['label'] ?? '' }}</span><span>{{ $timeline[intdiv($n, 2)]['label'] ?? '' }}</span><span>now</span></div>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2>Issues</h2>
                <div class="chips">
                    <a class="chip {{ ! $type ? 'on' : '' }}" href="{{ request()->fullUrlWithQuery(['type' => null]) }}">All types</a>
                    @foreach ($types as $key => $label)
                        <a class="chip {{ $type === $key ? 'on' : '' }}" href="{{ request()->fullUrlWithQuery(['type' => $key]) }}">{{ $label }}</a>
                    @endforeach
                    <a class="chip {{ $severity === 'critical' ? 'on' : '' }}" href="{{ request()->fullUrlWithQuery(['severity' => $severity === 'critical' ? null : 'critical']) }}">Critical only</a>
                </div>
            </div>

            @forelse ($issues as $issue)
                <details class="issue" @if ($loop->first) open @endif>
                    <summary>
                        <span class="dot {{ $issue->severity }}" title="{{ ucfirst($issue->severity) }}"></span>
                        <span>
                            <div class="msg">{{ $issue->message }}</div>
                            <div class="meta">
                                <span class="badge">{{ $types[$issue->type] ?? $issue->type }}</span>
                                @if ($issue->location)<span class="mono">{{ $issue->location }}</span>@endif
                                @if ($issue->paths->isNotEmpty())<span>/{{ ltrim($issue->paths->first(), '/') }}@if ($issue->paths->count() > 1) +{{ $issue->paths->count() - 1 }}@endif</span>@endif
                            </div>
                        </span>
                        <span class="count"><b>×{{ number_format($issue->occurrences) }}</b><small>{{ $issue->last_seen?->diffForHumans() }}</small></span>
                    </summary>
                    <div class="body">
                        <div class="block">
                            <h3>Fix <button class="copy" type="button" data-copy>Copy</button></h3>
                            <pre class="fix">{{ $issue->suggestion }}</pre>
                        </div>

                        @if ($issue->explain)
                            <div class="block">
                                <h3>Query plan (EXPLAIN)</h3>
                                <div class="flags">
                                    @foreach (array_unique($issue->explain['full_scans'] ?? []) as $table)
                                        <span class="flag">Full scan: {{ $table }}</span>
                                    @endforeach
                                    @if (! empty($issue->explain['uses_index']))<span class="flag good">Uses index</span>@endif
                                    @if (! empty($issue->explain['filesort']))<span class="flag warn">Sorts in DB</span>@endif
                                    @if (! empty($issue->explain['temporary']))<span class="flag warn">Temporary table</span>@endif
                                    @if (! empty($issue->explain['rows']))<span class="flag warn">~{{ number_format($issue->explain['rows']) }} rows</span>@endif
                                </div>
                                <pre>{{ implode("\n", $issue->explain['plan'] ?? []) }}</pre>
                            </div>
                        @endif

                        @if ($issue->sql)
                            <div class="block">
                                <h3>SQL <button class="copy" type="button" data-copy>Copy</button></h3>
                                <pre>{{ $issue->sql }}</pre>
                            </div>
                        @endif

                        <div class="meta">
                            <span>First seen {{ $issue->first_seen?->diffForHumans() }}</span>
                            @if ($issue->paths->count() > 1)<span>Routes: {{ $issue->paths->map(fn ($p) => '/'.ltrim($p, '/'))->implode(', ') }}</span>@endif
                        </div>
                    </div>
                </details>
            @empty
                <div class="empty">
                    @if ($stats['queries'] === 0)
                        <strong>Nothing recorded yet</strong>
                        Turn monitoring on with <code>DB_MONITOR_AUTO_MIDDLEWARE=true</code> (or the <code>db.monitor</code> middleware), then use your app.
                    @else
                        <strong>No issues 🎉</strong>
                        {{ number_format($stats['queries']) }} queries checked — nothing to fix{{ $type || $severity ? ' for this filter' : '' }}.
                    @endif
                </div>
            @endforelse
        </section>

        <section class="panel">
            <div class="panel-head"><h2>Heaviest routes</h2><span class="legend">by queries per request</span></div>
            @if ($routes->isEmpty())
                <div class="empty">No requests recorded in this window.</div>
            @else
                <div class="table-scroll">
                    <table>
                        <thead><tr><th>Route</th><th class="num">Requests</th><th class="num">Queries / request</th><th class="num">DB time / request</th></tr></thead>
                        <tbody>
                        @foreach ($routes as $route)
                            <tr>
                                <td class="mono">@if ($route->method)<span style="color:var(--muted)">{{ $route->method }}</span> @endif/{{ ltrim($route->path, '/') }}</td>
                                <td class="num">{{ number_format($route->requests) }}</td>
                                <td class="num" @if ($route->queries_per_request > config('db-monitor.max_queries_per_request', 50)) style="color:var(--critical);font-weight:600" @endif>{{ $route->queries_per_request }}</td>
                                <td class="num">{{ number_format($route->ms_per_request) }} ms</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif

    <footer>laravel-db-monitor · data kept {{ config('db-monitor.retention_days', 7) }} days</footer>
</div>
<script>
    document.querySelectorAll('[data-copy]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.preventDefault();
            var text = button.closest('.block').querySelector('pre').innerText;
            navigator.clipboard.writeText(text).then(function () {
                button.textContent = 'Copied';
                setTimeout(function () { button.textContent = 'Copy'; }, 1500);
            });
        });
    });
</script>
</body>
</html>
