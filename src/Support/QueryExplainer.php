<?php

namespace BenjdiaSaad\DbMonitor\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs EXPLAIN on a slow SELECT and boils the plan down to what matters:
 * which tables are fully scanned, whether an index is used, and whether the
 * database had to sort or build a temporary table.
 *
 * EXPLAIN (without ANALYZE) never executes the query itself.
 */
class QueryExplainer
{
    /**
     * @return array{full_scans: string[], uses_index: bool, filesort: bool, temporary: bool, rows: ?int, plan: string[]}|null
     */
    public function explain(string $sql, array $bindings = [], ?string $connection = null): ?array
    {
        if (! preg_match('/^\s*(\(\s*)?select\b/i', $sql)) {
            return null;
        }

        try {
            $db = DB::connection($connection);

            return match ($db->getDriverName()) {
                'mysql', 'mariadb' => $this->mysql($db->select('EXPLAIN '.$sql, $bindings)),
                'pgsql' => $this->pgsql($db->select('EXPLAIN (FORMAT JSON) '.$sql, $bindings)),
                'sqlite' => $this->sqlite($db->select('EXPLAIN QUERY PLAN '.$sql, $bindings)),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
    }

    private function mysql(array $rows): array
    {
        $result = $this->empty();

        foreach ($rows as $row) {
            $row = (array) $row;
            $table = $row['table'] ?? '?';
            $extra = (string) ($row['Extra'] ?? $row['extra'] ?? '');

            if (strtoupper((string) ($row['type'] ?? '')) === 'ALL') {
                $result['full_scans'][] = $table;
            }

            if (! empty($row['key'])) {
                $result['uses_index'] = true;
            }

            $result['filesort'] = $result['filesort'] || str_contains($extra, 'filesort');
            $result['temporary'] = $result['temporary'] || str_contains($extra, 'temporary');
            $result['rows'] = max($result['rows'] ?? 0, (int) ($row['rows'] ?? 0));
            $result['plan'][] = trim("{$table}: type=".($row['type'] ?? '?').', key='.($row['key'] ?? 'NULL').', rows='.($row['rows'] ?? '?')." {$extra}");
        }

        return $result;
    }

    private function pgsql(array $rows): array
    {
        $result = $this->empty();
        $json = json_decode((string) (array_values((array) ($rows[0] ?? []))[0] ?? '[]'), true);

        $walk = function (array $node, int $depth = 0) use (&$walk, &$result) {
            $type = $node['Node Type'] ?? '?';
            $relation = $node['Relation Name'] ?? null;

            if ($type === 'Seq Scan' && $relation) {
                $result['full_scans'][] = $relation;
            }

            if (str_contains($type, 'Index')) {
                $result['uses_index'] = true;
            }

            $result['filesort'] = $result['filesort'] || $type === 'Sort';
            // 'Plan Rows' is rows returned, not rows scanned, so it isn't reported as `rows`.
            $result['temporary'] = $result['temporary'] || $type === 'Materialize';
            $result['plan'][] = str_repeat('  ', $depth).$type.($relation ? " on {$relation}" : '').' (rows='.($node['Plan Rows'] ?? '?').')';

            foreach ($node['Plans'] ?? [] as $child) {
                $walk($child, $depth + 1);
            }
        };

        if (isset($json[0]['Plan'])) {
            $walk($json[0]['Plan']);
        }

        return $result;
    }

    private function sqlite(array $rows): array
    {
        $result = $this->empty();

        foreach ($rows as $row) {
            $detail = (string) (((array) $row)['detail'] ?? '');

            // "SCAN orders" is a full scan; "SCAN orders USING INDEX ..." is not.
            if (preg_match('/^SCAN (?:TABLE )?(\w+)(?!.*USING)/', $detail, $m)) {
                $result['full_scans'][] = $m[1];
            }

            if (str_contains($detail, 'USING') && str_contains($detail, 'INDEX')) {
                $result['uses_index'] = true;
            }

            $result['filesort'] = $result['filesort'] || str_contains($detail, 'TEMP B-TREE FOR ORDER BY');
            $result['temporary'] = $result['temporary'] || (str_contains($detail, 'TEMP B-TREE') && ! str_contains($detail, 'ORDER BY'));
            $result['plan'][] = $detail;
        }

        return $result;
    }

    private function empty(): array
    {
        return ['full_scans' => [], 'uses_index' => false, 'filesort' => false, 'temporary' => false, 'rows' => null, 'plan' => []];
    }
}
