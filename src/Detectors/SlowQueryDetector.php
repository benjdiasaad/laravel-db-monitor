<?php

namespace BenjdiaSaad\DbMonitor\Detectors;

use Closure;

class SlowQueryDetector implements DetectorInterface
{
    /**
     * $explain returns a summarised query plan (see Support\QueryExplainer)
     * that is attached to the finding, for at most $maxExplains queries.
     *
     * @param  (Closure(array): ?array)|null  $explain
     */
    public function __construct(
        private readonly int $thresholdMs,
        private readonly ?Closure $explain = null,
        private readonly int $maxExplains = 5,
    ) {}

    public function analyze(array $queries): array
    {
        $findings = [];
        $explained = 0;

        foreach ($queries as $query) {

            if ($query['duration_ms'] >= $this->thresholdMs) {

                $severity = $query['duration_ms'] >= ($this->thresholdMs * 5) ? 'critical' : 'warning';

                $findings[] = [
                    'type' => 'slow_query',
                    'severity' => $severity,
                    'message' => "Slow query detected: {$query['duration_ms']}ms (threshold: {$this->thresholdMs}ms)",
                    'context' => [
                        'sql' => strlen($query['sql']) > 500 ? substr($query['sql'], 0, 500).'...' : $query['sql'],
                        'duration_ms' => $query['duration_ms'],
                        'threshold_ms' => $this->thresholdMs,
                        'connection' => $query['connection'],
                        'location' => $query['location'] ?? null,
                    ],
                ];

                if ($this->explain && $explained < $this->maxExplains) {
                    $explained++;

                    if ($plan = ($this->explain)($query)) {
                        $findings[array_key_last($findings)]['context']['explain'] = $plan;
                    }
                }
            }
        }

        return $findings;
    }
}
