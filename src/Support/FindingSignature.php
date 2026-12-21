<?php

namespace BenjdiaSaad\DbMonitor\Support;

/**
 * A stable key for "the same issue": used to throttle notifications and to
 * group repeated findings on the dashboard.
 */
class FindingSignature
{
    public static function for(string $type, array $context, ?string $requestPath = null, ?string $message = null): string
    {
        $exact = isset($context['model'], $context['relation']) ? "{$context['model']}::{$context['relation']}" : null;
        $tableColumn = isset($context['table'], $context['column']) ? "{$context['table']}.{$context['column']}" : null;

        return md5($type.'|'.($exact ?? $context['sql_pattern'] ?? $context['sql'] ?? $tableColumn ?? $requestPath ?? $message));
    }
}
