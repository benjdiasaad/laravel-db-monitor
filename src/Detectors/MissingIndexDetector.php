<?php

namespace BenjdiaSaad\DbMonitor\Detectors;

use Closure;

class MissingIndexDetector implements DetectorInterface
{
    /**
     * $isIndexed checks the real schema: only columns it reports as
     * definitely not indexed (false) are flagged. Without it, every
     * frequently filtered column is reported.
     *
     * @param  (Closure(string, string, ?string): ?bool)|null  $isIndexed
     */
    public function __construct(
        private readonly int $minOccurrences,
        private readonly ?Closure $isIndexed = null,
    ) {}

    public function analyze(array $queries): array
    {
        $findings = [];

        $candidates = [];
        $connections = [];

        foreach ($queries as $query) {
            foreach ($this->extractWhereColumns($query['sql']) as [$table, $column]) {
                $key = "{$table}.{$column}";
                $candidates[$key] = ($candidates[$key] ?? 0) + 1;
                $connections[$key] ??= $query['connection'] ?? null;
            }
        }

        foreach ($candidates as $tableColumn => $count) {
            if ($count >= $this->minOccurrences) {
                [$table, $column] = explode('.', $tableColumn, 2);

                if ($table === 'unknown') {
                    continue;
                }

                if ($this->isIndexed && ($this->isIndexed)($table, $column, $connections[$tableColumn]) !== false) {
                    continue;
                }

                $findings[] = [
                    'type' => 'missing_index',
                    'severity' => 'warning',
                    'message' => "Missing index on `{$table}`.`{$column}` — used in {$count} queries",
                    'context' => [
                        'table' => $table,
                        'column' => $column,
                        'occurrences' => $count,
                        'suggestion' => "\$table->index('{$column}');",
                    ],
                ];
            }
        }

        usort($findings, fn ($a, $b) => $b['context']['occurrences'] <=> $a['context']['occurrences']);

        return $findings;
    }

    private function extractWhereColumns(string $sql): array
    {
        $pairs = [];

        // Unqualified columns (e.g. Eloquent's `where "user_id" = ?`) belong to the FROM table
        preg_match('/\bfrom\s+[`"]?(\w+)[`"]?/i', $sql, $from);
        $fromTable = $from[1] ?? 'unknown';

        preg_match_all(
            '/(?:[`"]?(\w+)[`"]?\.)?[`"]?(\w+)[`"]?\s*(?:=|LIKE|IN|>|<|>=|<=|<>|!=)/i',
            $sql, $matches, PREG_SET_ORDER
        );

        foreach ($matches as $match) {
            $table = $match[1] ?? '';
            $column = $match[2] ?? '';
            if ($column && ! in_array(strtolower($column), ['id', '1', '0'])) {
                $pairs[] = [$table ?: $fromTable, $column];
            }
        }

        return $pairs;
    }
}
