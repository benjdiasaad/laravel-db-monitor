<?php

use BenjdiaSaad\DbMonitor\DbMonitor;
use BenjdiaSaad\DbMonitor\Detectors\MissingIndexDetector;
use BenjdiaSaad\DbMonitor\Detectors\SlowQueryDetector;
use BenjdiaSaad\DbMonitor\Models\DbFinding;
use BenjdiaSaad\DbMonitor\Models\QueryLog;
use BenjdiaSaad\DbMonitor\Suggestions\SuggestionGenerator;
use BenjdiaSaad\DbMonitor\Support\IndexInspector;
use BenjdiaSaad\DbMonitor\Support\QueryExplainer;
use BenjdiaSaad\DbMonitor\Testing\InteractsWithDbMonitor;
use BenjdiaSaad\DbMonitor\Tests\Fixtures\Customer;
use BenjdiaSaad\DbMonitor\Tests\Fixtures\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\ExpectationFailedException;

uses(InteractsWithDbMonitor::class);

beforeEach(function () {
    Schema::create('customers', function (Blueprint $table) {
        $table->id();
        $table->string('email')->index();
        $table->string('city');
    });

    Schema::create('orders', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('customer_id'); // deliberately not indexed
        $table->string('status');
    });

    foreach (range(1, 6) as $i) {
        Customer::create(['email' => "c{$i}@example.com", 'city' => 'Paris']);
        Order::create(['customer_id' => $i, 'status' => 'paid']);
    }

    Route::middleware('db.monitor')->get('/orders', function () {
        return Order::all()->map(fn ($order) => $order->customer->email)->implode(',');
    });
});

// --- Missing indexes -------------------------------------------------------

it('reads real indexes from the schema', function () {
    $inspector = new IndexInspector;

    expect($inspector->isIndexed('customers', 'email'))->toBeTrue()
        ->and($inspector->isIndexed('customers', 'city'))->toBeFalse()
        ->and($inspector->isIndexed('orders', 'customer_id'))->toBeFalse()
        ->and($inspector->isIndexed('no_such_table', 'x'))->toBeNull();
});

it('only reports columns that are really missing an index', function () {
    $queries = array_merge(
        array_fill(0, 3, ['sql' => 'select * from "customers" where "email" = ?', 'connection' => 'testing']),
        array_fill(0, 3, ['sql' => 'select * from "customers" where "city" = ?', 'connection' => 'testing']),
        array_fill(0, 3, ['sql' => 'select * from "ghosts" where "name" = ?', 'connection' => 'testing']),
    );

    $inspector = new IndexInspector;
    $findings = (new MissingIndexDetector(3, fn ($t, $c, $conn) => $inspector->isIndexed($t, $c, $conn)))->analyze($queries);

    expect($findings)->toHaveCount(1)
        ->and($findings[0]['context'])->toMatchArray(['table' => 'customers', 'column' => 'city']);
});

it('skips indexed columns when analysing stored logs', function () {
    config(['db-monitor.missing_index_min_occurrences' => 2]);

    QueryLog::insert(array_fill(0, 3, [
        'sql' => 'select * from "customers" where "email" = ?', 'bindings' => '[]', 'duration_ms' => 1,
        'connection' => 'testing', 'request_id' => 'r1', 'request_path' => 'x', 'created_at' => now(), 'updated_at' => now(),
    ]));

    $types = collect(app(DbMonitor::class)->analyzeStoredLogs())->pluck('type');

    expect($types)->not->toContain('missing_index');
});

// --- EXPLAIN ---------------------------------------------------------------

it('explains a query that scans the whole table', function () {
    $plan = (new QueryExplainer)->explain('select * from "orders" where "customer_id" = ?', [3]);

    expect($plan['full_scans'])->toBe(['orders'])
        ->and($plan['uses_index'])->toBeFalse();
});

it('explains a query that uses an index', function () {
    $plan = (new QueryExplainer)->explain('select * from "customers" where "email" = ?', ['c1@example.com']);

    expect($plan['full_scans'])->toBe([])
        ->and($plan['uses_index'])->toBeTrue();
});

it('never explains statements that are not SELECTs', function () {
    expect((new QueryExplainer)->explain('delete from "orders"'))->toBeNull()
        ->and(Order::count())->toBe(6);
});

it('attaches the plan to slow query findings and suggests the index', function () {
    $query = ['sql' => 'select * from "orders" where "customer_id" = ?', 'bindings' => [3], 'duration_ms' => 900, 'connection' => 'testing'];

    $findings = (new SlowQueryDetector(500, fn ($q) => (new QueryExplainer)->explain($q['sql'], $q['bindings'], $q['connection'])))->analyze([$query]);
    $suggestion = SuggestionGenerator::forFinding($findings[0]);

    expect($findings[0]['context']['explain']['full_scans'])->toBe(['orders'])
        ->and($suggestion)->toContain('full table scan on `orders`')
        ->and($suggestion)->toContain('db:fix --table=orders --column=customer_id');
});

it('does not log its own EXPLAIN queries', function () {
    config(['db-monitor.slow_query_threshold_ms' => 0]);

    $this->get('/orders')->assertOk();

    expect(QueryLog::where('sql', 'like', '%EXPLAIN%')->count())->toBe(0)
        ->and(DbFinding::where('type', 'slow_query')->first()->context)->toHaveKey('explain');
});

// --- Exact N+1 -------------------------------------------------------------

it('names the exact model and relation behind an N+1', function () {
    $this->get('/orders')->assertOk();

    $finding = DbFinding::where('type', 'n_plus_one')->sole();

    expect($finding->message)->toBe('N+1: Order::customer was lazy-loaded 6 times')
        ->and($finding->context)->toMatchArray(['exact' => true, 'model' => Order::class, 'relation' => 'customer', 'count' => 6])
        ->and($finding->context['location'])->toContain('AccurateDetectionTest.php');
});

it('does not change behaviour for apps that allow lazy loading', function () {
    $this->get('/orders')->assertOk()->assertSee('c1@example.com');
});

it('still throws for apps that prevent lazy loading', function () {
    Model::preventLazyLoading();

    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/orders'))->toThrow(LazyLoadingViolationException::class);
});

it("still calls the app's own lazy loading handler", function () {
    $seen = [];
    Model::preventLazyLoading();
    Model::handleLazyLoadingViolationUsing(function ($model, $relation) use (&$seen) {
        $seen[] = $relation;
    });

    $this->get('/orders')->assertOk();

    expect($seen)->toHaveCount(6)
        ->and(DbFinding::where('type', 'n_plus_one')->value('context')['relation'])->toBe('customer');
});

it('reports the relation in test assertions', function () {
    expect(fn () => $this->assertNoNPlusOneQueries(fn () => Order::all()->each(fn ($o) => $o->customer)))
        ->toThrow(ExpectationFailedException::class, "->with('customer')");

    $this->assertNoNPlusOneQueries(fn () => Order::with('customer')->get()->each(fn ($o) => $o->customer));
});

it('exposes lazy loads on profiles', function () {
    $profile = app(DbMonitor::class)->profile(fn () => Order::all()->each(fn ($o) => $o->customer));

    expect($profile->lazyLoads)->toHaveCount(6)
        ->and($profile->findingsOfType('n_plus_one')[0]['context']['relation'])->toBe('customer');
});

it('can turn exact N+1 detection off', function () {
    config(['db-monitor.detect_lazy_loading' => false]);

    $this->get('/orders')->assertOk();

    expect(DbFinding::where('type', 'n_plus_one')->value('context'))->not->toHaveKey('relation');
});
