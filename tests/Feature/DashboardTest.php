<?php

use BenjdiaSaad\DbMonitor\DbMonitorServiceProvider;
use BenjdiaSaad\DbMonitor\Models\DbFinding;
use BenjdiaSaad\DbMonitor\Models\QueryLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

function finding(array $attributes = []): DbFinding
{
    return DbFinding::create($attributes + [
        'type' => 'n_plus_one',
        'severity' => 'warning',
        'message' => 'N+1: Order::customer was lazy-loaded 12 times',
        'context' => ['exact' => true, 'model' => 'App\Models\Order', 'relation' => 'customer', 'count' => 12, 'location' => 'app/Http/Controllers/OrderController.php:42'],
        'request_path' => 'orders',
    ]);
}

beforeEach(function () {
    $this->app['env'] = 'local';
});

// Migrations roll back in tearDown, which asks for confirmation in production.
afterEach(function () {
    $this->app['env'] = 'testing';
});

it('is only open in the local environment by default', function () {
    $this->get('/db-monitor')->assertOk();

    $this->app['env'] = 'production';

    $this->get('/db-monitor')->assertForbidden();
});

it('respects a custom viewDbMonitor gate', function () {
    $this->app['env'] = 'production';
    Gate::define('viewDbMonitor', fn ($user = null) => true);

    $this->get('/db-monitor')->assertOk();
});

it('groups repeated findings into one issue with its fix', function () {
    finding();
    finding();
    finding(['type' => 'slow_query', 'severity' => 'critical', 'message' => 'Slow query detected: 2400ms (threshold: 500ms)', 'context' => [
        'sql' => 'select * from "orders" where "customer_id" = ?', 'duration_ms' => 2400,
        'explain' => ['full_scans' => ['orders'], 'uses_index' => false, 'filesort' => false, 'temporary' => false, 'rows' => 120000, 'plan' => ['SCAN orders']],
    ]]);

    $this->get('/db-monitor')
        ->assertOk()
        ->assertSeeInOrder(['Slow query detected: 2400ms', 'N+1: Order::customer was lazy-loaded 12 times'])
        ->assertSee('×2')
        ->assertSee('Full scan: orders')
        ->assertSee('db:fix --table=orders --column=customer_id')
        ->assertSee("Order::with('customer')->get()")
        ->assertSee('app/Http/Controllers/OrderController.php:42');
});

it('filters by type, severity and time window', function () {
    finding();
    finding(['type' => 'duplicate_query', 'message' => 'Duplicate thing', 'context' => ['sql' => 'select 1', 'count' => 3]]);
    finding(['message' => 'Old N+1', 'context' => ['sql_pattern' => 'old']])->forceFill(['created_at' => now()->subDays(3)])->save();

    $this->get('/db-monitor?type=duplicate_query')->assertSee('Duplicate thing')->assertDontSee('lazy-loaded 12 times');
    $this->get('/db-monitor?severity=critical')->assertDontSee('Duplicate thing');
    $this->get('/db-monitor?hours=24')->assertDontSee('Old N+1');
    $this->get('/db-monitor?hours=168')->assertSee('Old N+1');
    $this->get('/db-monitor?hours=999&type=<script>')->assertOk();
});

it('ranks routes by queries per request', function () {
    $rows = [];
    foreach (range(1, 30) as $i) {
        $rows[] = ['sql' => 'select ?', 'bindings' => '[]', 'duration_ms' => 2, 'connection' => 'testing', 'request_id' => 'a', 'request_path' => 'heavy', 'request_method' => 'GET', 'created_at' => now(), 'updated_at' => now()];
    }
    $rows[] = ['sql' => 'select ?', 'bindings' => '[]', 'duration_ms' => 1, 'connection' => 'testing', 'request_id' => 'b', 'request_path' => 'light', 'request_method' => 'GET', 'created_at' => now(), 'updated_at' => now()];
    QueryLog::insert($rows);

    $this->get('/db-monitor')->assertSeeInOrder(['/heavy', '30', '/light']);
});

it('shows a friendly message before any data is recorded', function () {
    $this->get('/db-monitor')->assertSee('Nothing recorded yet');
});

it('explains what to do when the migrations have not run', function () {
    Schema::drop('db_monitor_findings');

    $this->get('/db-monitor')->assertOk()->assertSee('vendor:publish --tag=db-monitor-migrations');
});

it('does not monitor its own dashboard requests', function () {
    config(['db-monitor.auto_register_middleware' => true]);
    DB::enableQueryLog();

    $this->withMiddleware()->get('/db-monitor')->assertOk();

    expect(QueryLog::count())->toBe(0);
});

it('can be turned off or moved', function () {
    config(['db-monitor.dashboard.path' => 'admin/db']);
    (new DbMonitorServiceProvider($this->app))->boot();
    $this->app['router']->getRoutes()->refreshNameLookups();

    $this->get('/admin/db')->assertOk();
});
