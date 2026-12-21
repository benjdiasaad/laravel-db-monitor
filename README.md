# Laravel DB Monitor

**Find slow queries, N+1s and missing indexes in your Laravel app — with the exact `file:line` and a ready-to-run fix.**

[![Tests](https://github.com/benjdiasaad/laravel-db-monitor/actions/workflows/tests.yml/badge.svg)](https://github.com/benjdiasaad/laravel-db-monitor/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/benjdiasaad/laravel-db-monitor?style=flat-square)](https://packagist.org/packages/benjdiasaad/laravel-db-monitor)
[![Total Downloads](https://img.shields.io/packagist/dt/benjdiasaad/laravel-db-monitor?style=flat-square)](https://packagist.org/packages/benjdiasaad/laravel-db-monitor)
![Laravel](https://img.shields.io/badge/Laravel-12%20%7C%2013-red?style=flat-square&logo=laravel)
![PHP](https://img.shields.io/badge/PHP-8.3%2B-blue?style=flat-square&logo=php)
[![License](https://img.shields.io/packagist/l/benjdiasaad/laravel-db-monitor?style=flat-square)](LICENSE.md)

```
▶ N PLUS ONE
  ● N+1: Order::customer was lazy-loaded 47 times
    Path: api/orders
    Source: app/Http/Controllers/OrderController.php:42
    💡 Eager load the relation to replace 47 queries with 1:
    💡     Order::with('customer')->get()

▶ SLOW QUERY
  ● Slow query detected: 1240ms (threshold: 500ms)
    Source: app/Http/Controllers/ReportController.php:18
    💡 EXPLAIN: full table scan on `orders` (~1,200,000 rows) — no index is used.
    💡   php artisan db:fix --table=orders --column=customer_id
```

- 🔁 **N+1 queries** — the exact `Model::relation` and the line that triggered it
- 🐢 **Slow queries** — with `EXPLAIN` showing full table scans and missing indexes
- 🗂️ **Missing indexes** — checked against your real schema, and `db:fix` writes the migration
- ♻️ **Duplicate queries** and **query-heavy requests**
- 📊 **Web dashboard** at `/db-monitor` — issues grouped with their fix, `EXPLAIN` plans, and your heaviest routes
- 🧪 **Test assertions** like `assertNoNPlusOneQueries()` to stop regressions in CI
- 📬 **Mail / Slack alerts** for critical issues, throttled

Works with MySQL, MariaDB, PostgreSQL, SQLite and SQL Server.

---

## ⚡ Quick start (60 seconds)

```bash
composer require benjdiasaad/laravel-db-monitor
php artisan vendor:publish --tag=db-monitor-migrations && php artisan migrate
echo "DB_MONITOR_AUTO_MIDDLEWARE=true" >> .env
```

Browse your app for a minute, then open **`/db-monitor`** in your browser — or run:

```bash
php artisan db:report
```

---

## 🤔 Why not just Telescope or Debugbar?

They're great for *looking at* queries. DB Monitor *judges* them and tells you what to do.

| | Debugbar | Telescope | **DB Monitor** |
|---|:---:|:---:|:---:|
| Shows queries per request | ✅ | ✅ | ✅ |
| Flags N+1 / duplicate / slow queries automatically | ➖ | ➖ | ✅ |
| Names the exact `Model::relation` behind an N+1 | ❌ | ❌ | ✅ |
| Runs `EXPLAIN` on slow queries | ❌ | ❌ | ✅ |
| Points to the `file:line` in your code | ✅ | ✅ | ✅ |
| Suggests the fix (eager load, index) | ❌ | ❌ | ✅ |
| Generates index migrations | ❌ | ❌ | ✅ |
| Fails your test suite / CI on regressions | ❌ | ❌ | ✅ |
| Alerts you from production | ❌ | ❌ | ✅ |

They also work fine side by side — DB Monitor ignores the Telescope, Debugbar and Horizon routes by default.

---

## 🛡️ Is it safe in production?

Yes, it's built for it:

- **No added latency** — analysis runs in `terminate()`, after the response is sent.
- **Sampling** — `DB_MONITOR_SAMPLE_RATE=0.1` monitors 10% of traffic.
- **Bounded storage** — logs are pruned after `DB_MONITOR_RETENTION` days (`db:clear`).
- **No alert spam** — the same issue notifies at most once per throttle window.
- **Kill switch** — `DB_MONITOR_ENABLED=false`.

---

## 🆕 What's New in v2.1

Fewer false alarms, more exact answers:

- **Exact N+1s** — uses Eloquent's lazy-loading hook to report `Order::customer was lazy-loaded 47 times` instead of a guess from repeated SQL. Your app's behaviour doesn't change: relations still load, and if you already use `Model::preventLazyLoading()`, your handler or exception still runs.
- **`EXPLAIN` on slow queries** — shows full table scans, index use and filesorts (MySQL, MariaDB, PostgreSQL, SQLite). It never runs the query itself.
- **Missing indexes checked against your schema** — columns that are already indexed (or lead a composite index) are no longer reported.
- Fix suggestions now work with PostgreSQL/SQLite quoting.

See the [changelog](CHANGELOG.md) for v2.0 and earlier.

---

## 📦 Installation

```bash
composer require benjdiasaad/laravel-db-monitor
php artisan vendor:publish --tag=db-monitor-config
php artisan vendor:publish --tag=db-monitor-migrations
php artisan migrate
```

Turn on monitoring for every request:

```env
DB_MONITOR_AUTO_MIDDLEWARE=true
```

Or add it yourself in `bootstrap/app.php`, or per route with the `db.monitor` alias:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [
        \BenjdiaSaad\DbMonitor\Http\Middleware\MonitorQueries::class,
    ]);
})
```

---

## 📊 Dashboard

Open `/db-monitor` to see issues grouped by cause (worst first, with the fix and a copy button), the `EXPLAIN` plan for slow queries, findings over time, and your heaviest routes by queries per request. No build step, no CDN — it's one Blade page.

It's open in the `local` environment only. To allow it elsewhere, define the gate in your `AppServiceProvider`:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewDbMonitor', fn ($user) => $user?->is_admin);
```

```env
DB_MONITOR_DASHBOARD=true          # set false to turn the route off
DB_MONITOR_DASHBOARD_PATH=db-monitor
```

---

## 🔧 Configuration

Common `.env` options:

```env
DB_MONITOR_ENABLED=true
DB_MONITOR_SAMPLE_RATE=1.0          # 0.1 = monitor 10% of requests
DB_MONITOR_SLOW_THRESHOLD=500       # ms
DB_MONITOR_N1_THRESHOLD=10
DB_MONITOR_MAX_QUERIES=50           # query budget per request
DB_MONITOR_JOBS=false               # also monitor queued jobs
DB_MONITOR_NOTIFY=admin@yourapp.com
DB_MONITOR_NOTIFY_SEVERITY=critical
DB_MONITOR_RETENTION=7              # days
DB_MONITOR_DETECT_LAZY_LOADING=true # exact Model::relation N+1s
DB_MONITOR_EXPLAIN=true             # EXPLAIN slow SELECTs (max 5 per request)
```

Every option is documented in `config/db-monitor.php`, including turning detectors on/off, ignoring queries by regex, excluding paths, and adding custom detectors.

---

## 🚀 Usage

```bash
php artisan db:report
```

| Command | Description |
|---------|------------|
| `db:report` | Database health report (`--hours`, `--type`, `--severity`) |
| `db:report --json` | JSON output |
| `db:report --fail-on=critical` | Exit code 1 if critical issues exist (for CI) |
| `db:analyze --hours=24` | Analyze stored query logs |
| `db:fix --table=orders --column=user_id` | Generate an index migration |
| `db:fix --all [--dry-run]` | Generate migrations for all missing indexes |
| `db:clear --days=7` / `--all` | Delete old logs and findings |

---

## 🧪 Testing Helpers

Catch N+1s and query regressions in your test suite:

```php
use BenjdiaSaad\DbMonitor\Testing\InteractsWithDbMonitor;

uses(InteractsWithDbMonitor::class);

it('loads orders efficiently', function () {
    $this->assertNoNPlusOneQueries(fn () => $this->get('/orders'));
    $this->assertMaxQueries(10, fn () => $this->get('/dashboard'));
    $this->assertNoDuplicateQueries(fn () => $this->get('/settings'));
    $this->assertNoSlowQueries(fn () => $this->get('/reports'), thresholdMs: 200);
});
```

Failures list the SQL and the `file:line` that ran it.

Profile any block of code:

```php
use BenjdiaSaad\DbMonitor\Facades\DbMonitor;

$profile = DbMonitor::profile(fn () => $orderService->export());

$profile->queryCount();          // 128
$profile->totalTimeMs();         // 940
$profile->hasIssues('n_plus_one');
```

---

## 📬 Notifications & Events

```php
// config/db-monitor.php
'notify' => [
    'mail' => 'admin@yourapp.com',
    'slack' => env('DB_MONITOR_SLACK_WEBHOOK'), // needs laravel/slack-notification-channel
],
'notification_channels' => ['mail', 'slack'],
```

The same issue alerts at most once every 60 minutes (`DB_MONITOR_NOTIFY_THROTTLE`).

Every stored finding also dispatches `BenjdiaSaad\DbMonitor\Events\FindingRecorded`, so you can log it or send it to Sentry.

---

## 🧹 Pruning Old Logs

```php
// routes/console.php
Schedule::command('db:clear --days=7')->daily();
```

---

## ⬆️ Upgrading from 1.x

1. Use PHP 8.3+ and Laravel 12 or 13.
2. Publish and run the new migration (adds the `location` column):

   ```bash
   php artisan vendor:publish --tag=db-monitor-migrations
   php artisan migrate
   ```

3. Two new detectors are on by default: `duplicate_query` and `too_many_queries`. Turn them off under `detectors` in the config if you don't want them.

---

## 🤝 Contributing

Ideas for new detectors, bug reports and PRs are welcome — see [CONTRIBUTING.md](CONTRIBUTING.md). Questions go to [Discussions](https://github.com/benjdiasaad/laravel-db-monitor/discussions). Changes are listed in [CHANGELOG.md](CHANGELOG.md).

If this package saved you a slow page, a ⭐ helps other developers find it.

## 📄 License

MIT — see [LICENSE.md](LICENSE.md).

**Author:** [Benjdia Saad](https://github.com/benjdiasaad)
