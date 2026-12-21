<?php

namespace BenjdiaSaad\DbMonitor\Http\Controllers;

use BenjdiaSaad\DbMonitor\Dashboard\DashboardData;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class DashboardController extends Controller
{
    public const WINDOWS = [1 => 'Last hour', 24 => 'Last 24 hours', 168 => 'Last 7 days'];

    public const TYPES = [
        'n_plus_one' => 'N+1',
        'slow_query' => 'Slow query',
        'missing_index' => 'Missing index',
        'duplicate_query' => 'Duplicate query',
        'too_many_queries' => 'Too many queries',
    ];

    public function __invoke(Request $request)
    {
        if (! DashboardData::tablesExist()) {
            return response()->view('db-monitor::dashboard', ['missingTables' => true]);
        }

        $hours = array_key_exists((int) $request->query('hours'), self::WINDOWS) ? (int) $request->query('hours') : 24;
        $type = array_key_exists((string) $request->query('type'), self::TYPES) ? $request->query('type') : null;
        $severity = in_array($request->query('severity'), ['warning', 'critical'], true) ? $request->query('severity') : null;

        $data = new DashboardData($hours, $type, $severity);
        $issues = $data->issues();

        return response()->view('db-monitor::dashboard', [
            'missingTables' => false,
            'hours' => $hours,
            'type' => $type,
            'severity' => $severity,
            'issues' => $issues,
            'stats' => $data->stats($issues),
            'routes' => $data->routes(),
            'timeline' => $data->timeline(),
            'windows' => self::WINDOWS,
            'types' => self::TYPES,
        ]);
    }
}
