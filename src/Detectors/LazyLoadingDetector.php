<?php

namespace BenjdiaSaad\DbMonitor\Detectors;

/**
 * Turns lazy-loading violations reported by Eloquent into exact N+1
 * findings: we know the model, the relation and the line that touched it.
 */
class LazyLoadingDetector
{
    public function __construct(private readonly int $threshold) {}

    /**
     * @param  array<int, array{model: string, relation: string, location: ?string}>  $lazyLoads
     */
    public function analyze(array $lazyLoads): array
    {
        $grouped = [];

        foreach ($lazyLoads as $load) {
            $grouped[$load['model'].'::'.$load['relation'].'@'.($load['location'] ?? '')][] = $load;
        }

        $findings = [];

        foreach ($grouped as $group) {
            $count = count($group);

            if ($count < $this->threshold) {
                continue;
            }

            ['model' => $model, 'relation' => $relation, 'location' => $location] = $group[0];
            $short = class_basename($model);

            $findings[] = [
                'type' => 'n_plus_one',
                'severity' => $count >= ($this->threshold * 3) ? 'critical' : 'warning',
                'message' => "N+1: {$short}::{$relation} was lazy-loaded {$count} times",
                'context' => [
                    'exact' => true,
                    'model' => $model,
                    'relation' => $relation,
                    'count' => $count,
                    'threshold' => $this->threshold,
                    'location' => $location,
                ],
            ];
        }

        return $findings;
    }
}
