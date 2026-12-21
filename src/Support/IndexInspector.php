<?php

namespace BenjdiaSaad\DbMonitor\Support;

use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Answers "is this column already indexed?" by reading the real schema.
 * A column counts as indexed when it is the first column of any index
 * (including the primary key), since only then can a WHERE on it use it.
 */
class IndexInspector
{
    /** @var array<string, array<int, string>|null> */
    private array $leadingColumns = [];

    /**
     * true = indexed, false = not indexed, null = unknown (table not found, or
     * the schema could not be read). Callers should not report unknowns.
     */
    public function isIndexed(string $table, string $column, ?string $connection = null): ?bool
    {
        $key = ($connection ?? 'default').'|'.$table;

        if (! array_key_exists($key, $this->leadingColumns)) {
            $this->leadingColumns[$key] = $this->load($table, $connection);
        }

        $columns = $this->leadingColumns[$key];

        return $columns === null ? null : in_array(strtolower($column), $columns, true);
    }

    private function load(string $table, ?string $connection): ?array
    {
        try {
            $schema = Schema::connection($connection);

            if (! $schema->hasTable($table)) {
                return null;
            }

            return array_values(array_unique(array_map(
                fn ($index) => strtolower($index['columns'][0] ?? ''),
                $schema->getIndexes($table)
            )));
        } catch (Throwable) {
            return null;
        }
    }
}
