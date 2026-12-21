<?php

namespace BenjdiaSaad\DbMonitor\Dashboard;

use BenjdiaSaad\DbMonitor\Models\DbFinding;
use BenjdiaSaad\DbMonitor\Models\QueryLog;
use BenjdiaSaad\DbMonitor\Suggestions\SuggestionGenerator;
use BenjdiaSaad\DbMonitor\Support\FindingSignature;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Everything the dashboard shows, read from the findings and query logs.
 */
class DashboardData
{
    /** Findings older than this many rows into the window are not grouped. */
    private const MAX_FINDINGS = 5000;

    public function __construct(
        private readonly int $hours,
        private readonly ?string $type = null,
        private readonly ?string $severity = null,
    ) {}

    /**
     * Repeated findings of the same issue, grouped and sorted worst first.
     */
    public function issues(): Collection
    {
        $query = DbFinding::where('created_at', '>=', $this->since())
            ->when($this->type, fn ($q) => $q->where('type', $this->type))
            ->when($this->severity, fn ($q) => $q->where('severity', $this->severity))
            ->latest('created_at')->latest('id')
            ->limit(self::MAX_FINDINGS);

        return $query->get()
            ->groupBy(fn (DbFinding $f) => FindingSignature::for($f->type, $f->context ?? [], $f->request_path, $f->message))
            ->map(function (Collection $group, string $signature) {
                /** @var DbFinding $latest */
                $latest = $group->first();
                $context = $latest->context ?? [];

                return (object) [
                    'signature' => $signature,
                    'type' => $latest->type,
                    'severity' => $group->contains('severity', 'critical') ? 'critical' : 'warning',
                    'message' => $latest->message,
                    'occurrences' => $group->count(),
                    'paths' => $group->pluck('request_path')->filter()->unique()->take(5)->values(),
                    'location' => $context['location'] ?? null,
                    'sql' => $context['sample_sql'] ?? $context['sql'] ?? null,
                    'explain' => $context['explain'] ?? null,
                    // The generator indents continuation lines for the terminal; flatten that here.
                    'suggestion' => preg_replace('/^ {4}/m', '', SuggestionGenerator::forFinding(['type' => $latest->type, 'context' => $context])),
                    'first_seen' => $group->last()->created_at,
                    'last_seen' => $latest->created_at,
                ];
            })
            ->sortBy([
                fn ($a, $b) => ($b->severity === 'critical') <=> ($a->severity === 'critical'),
                fn ($a, $b) => $b->occurrences <=> $a->occurrences,
            ])
            ->values();
    }

    public function stats(Collection $issues): array
    {
        $logs = QueryLog::where('created_at', '>=', $this->since());

        return [
            'issues' => $issues->count(),
            'critical' => $issues->where('severity', 'critical')->count(),
            'requests' => (clone $logs)->distinct()->count('request_id'),
            'queries' => (clone $logs)->count(),
            'slowest_ms' => (int) (clone $logs)->max('duration_ms'),
        ];
    }

    /**
     * Routes ranked by queries per request.
     */
    public function routes(int $limit = 10): Collection
    {
        return QueryLog::where('created_at', '>=', $this->since())
            ->whereNotNull('request_path')
            ->select('request_path', 'request_method')
            ->selectRaw('count(*) as queries, count(distinct request_id) as requests, sum(duration_ms) as total_ms')
            ->groupBy('request_path', 'request_method')
            ->get()
            ->map(function ($row) {
                $requests = max(1, (int) $row->requests);

                return (object) [
                    'path' => $row->request_path,
                    'method' => $row->request_method,
                    'requests' => $requests,
                    'queries_per_request' => round($row->queries / $requests, 1),
                    'ms_per_request' => (int) round($row->total_ms / $requests),
                ];
            })
            ->sortByDesc('queries_per_request')
            ->take($limit)
            ->values();
    }

    /**
     * Findings per time bucket, for the activity chart.
     *
     * @return array<int, array{label: string, warning: int, critical: int}>
     */
    public function timeline(): array
    {
        $bucketHours = $this->hours <= 24 ? 1 : 6;
        $buckets = (int) ceil($this->hours / $bucketHours);
        $start = now()->startOfHour()->subHours(($buckets - 1) * $bucketHours);

        $series = [];
        for ($i = 0; $i < $buckets; $i++) {
            $at = $start->copy()->addHours($i * $bucketHours);
            $series[] = ['label' => $at->format($bucketHours === 1 ? 'H:00' : 'D H:00'), 'warning' => 0, 'critical' => 0];
        }

        DbFinding::where('created_at', '>=', $start)
            ->when($this->type, fn ($q) => $q->where('type', $this->type))
            ->when($this->severity, fn ($q) => $q->where('severity', $this->severity))
            ->select('severity', 'created_at')
            ->limit(self::MAX_FINDINGS * 4)
            ->get()
            ->each(function ($f) use (&$series, $start, $bucketHours, $buckets) {
                $i = intdiv((int) $start->diffInHours(Carbon::parse($f->created_at), true), $bucketHours);

                if ($i >= 0 && $i < $buckets) {
                    $series[$i][$f->severity === 'critical' ? 'critical' : 'warning']++;
                }
            });

        return $series;
    }

    public static function tablesExist(): bool
    {
        $schema = DB::connection((new DbFinding)->getConnectionName())->getSchemaBuilder();

        return $schema->hasTable('db_monitor_findings') && $schema->hasTable('db_monitor_query_logs');
    }

    private function since(): Carbon
    {
        return now()->subHours($this->hours);
    }
}
