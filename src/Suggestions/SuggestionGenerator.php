<?php

namespace BenjdiaSaad\DbMonitor\Suggestions;

class SuggestionGenerator
{
    public static function forFinding(array $finding): string
    {
        return match ($finding['type']) {
            'slow_query' => self::forSlowQuery($finding['context']),
            'n_plus_one' => self::forNPlusOne($finding['context']),
            'missing_index' => self::forMissingIndex($finding['context']),
            'duplicate_query' => self::forDuplicateQuery($finding['context']),
            'too_many_queries' => self::forTooManyQueries($finding['context']),
            default => 'Review the query manually.',
        };
    }

    private static function forSlowQuery(array $context): string
    {
        $sql = strtolower($context['sample_sql'] ?? $context['sql'] ?? '');
        $column = self::extractWhereColumn($sql);
        $table = self::extractTable($sql);
        $lines = [];

        if ($plan = $context['explain'] ?? null) {
            foreach (array_unique($plan['full_scans'] ?? []) as $scanned) {
                $rows = $plan['rows'] ? ' (~'.number_format($plan['rows']).' rows)' : '';
                $lines[] = "EXPLAIN: full table scan on `{$scanned}`{$rows} — no index is used.";

                if ($column && $scanned === $table) {
                    $lines[] = "  php artisan db:fix --table={$table} --column={$column}";
                }
            }

            if (! empty($plan['filesort'])) {
                $lines[] = 'EXPLAIN: the database sorts the rows itself — index the ORDER BY column.';
            }

            if (! empty($plan['temporary'])) {
                $lines[] = 'EXPLAIN: a temporary table is built — check GROUP BY / DISTINCT.';
            }

            if (empty($plan['full_scans']) && ! empty($plan['uses_index'])) {
                $lines[] = 'EXPLAIN: an index is used — the cost is likely the number of rows returned.';
            }
        }

        $lines[] = 'Use select() to avoid SELECT *:';
        $lines[] = "  {$table}::select('id', 'name', ...)->...";

        $indexAlreadySuggested = in_array($table, $context['explain']['full_scans'] ?? [], true);

        if ($column && $table && ! $indexAlreadySuggested) {
            $lines[] = 'Add an index on the WHERE column:';
            $lines[] = "  php artisan db:fix --table={$table} --column={$column}";
        }

        $lines[] = 'Add pagination to limit rows returned:';
        $lines[] = '  ->paginate(25)';

        return implode("\n    ", $lines);
    }

    private static function forNPlusOne(array $context): string
    {
        $count = $context['count'] ?? 'many';
        if (! empty($context['exact'])) {
            $model = class_basename($context['model']);
            $relation = $context['relation'];

            return "Eager load the relation to replace {$count} queries with 1:\n".
                   "    {$model}::with('{$relation}')->get()\n".
                   "    or, on an existing collection: \$items->load('{$relation}')";
        }

        $sql = strtolower($context['sample_sql'] ?? $context['sql_pattern'] ?? '');
        $table = self::extractTable($sql);
        $relation = self::guessRelation($table);

        return "Add eager loading to avoid {$count} queries:\n".
               "    Model::with('{$relation}')->get()\n".
               "    (Replace 'Model' with your actual model name)";
    }

    private static function forMissingIndex(array $context): string
    {
        $table = $context['table'] ?? 'your_table';
        $column = $context['column'] ?? 'your_column';

        return "Auto-generate the migration:\n".
               "    php artisan db:fix --table={$table} --column={$column}\n".
               '    Then run: php artisan migrate';
    }

    private static function forDuplicateQuery(array $context): string
    {
        $count = $context['count'] ?? 'many';

        return "The exact same query ran {$count} times. Reuse the result:\n".
               "    Load it once and pass it around, or memoize it:\n".
               "    once(fn () => ...) or Cache::remember('key', 60, fn () => ...)";
    }

    private static function forTooManyQueries(array $context): string
    {
        $count = $context['count'] ?? 'many';
        $max = $context['max_queries'] ?? '?';

        return "This request ran {$count} queries (limit: {$max}).\n".
               "    Eager load relations with ->with(), use withCount() for counts,\n".
               '    and turn on Model::preventLazyLoading() in development.';
    }

    private static function extractTable(string $sql): string
    {
        preg_match('/from\s+[`"\[]?(\w+)[`"\]]?/i', $sql, $matches);

        return $matches[1] ?? 'your_table';
    }

    private static function extractWhereColumn(string $sql): string
    {
        preg_match('/where\s+(?:[`"\[]?\w+[`"\]]?\.)?[`"\[]?(\w+)[`"\]]?\s*=/i', $sql, $matches);

        return $matches[1] ?? '';
    }

    private static function guessRelation(string $table): string
    {
        // Remove trailing 's' to guess singular relation name
        return rtrim($table, 's');
    }
}
