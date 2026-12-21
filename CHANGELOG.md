# Changelog

All notable changes to `laravel-db-monitor` are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [2.2.0]

### Added
- Web dashboard at `/db-monitor`: issues grouped by cause with fix and copy button, `EXPLAIN` plans, findings over time, heaviest routes. Guarded by the `viewDbMonitor` gate (local only by default); configurable under `dashboard`.

### Fixed
- Fix suggestions no longer fail on findings with incomplete context, and no longer suggest the same `db:fix` twice.

## [2.1.0]

### Added
- Exact N+1 detection through Eloquent's lazy-loading hook: findings name the model and relation (`Order::customer`) and suggest the `with()` call. Existing `preventLazyLoading()` handlers and exceptions keep working. Toggle with `detect_lazy_loading`.
- `EXPLAIN` for slow SELECT queries on MySQL, MariaDB, PostgreSQL and SQLite; the plan is stored on the finding and drives the fix suggestion. Toggle with `explain_slow_queries`, cap with `explain_max_per_request`.
- `Profile::$lazyLoads`, and `assertNoNPlusOneQueries()` failures now name the relation to eager load.
- `LICENSE.md`, contributing guide, security policy, issue and PR templates, Pint check in CI.

### Fixed
- Missing-index detection no longer reports columns that are already indexed; it reads the real schema and ignores tables it can't find.
- Fix suggestions now understand double-quoted identifiers (PostgreSQL, SQLite).
- The monitor's own `EXPLAIN` and schema queries are never recorded.

### Changed
- Codebase formatted with Laravel Pint; installed package no longer ships tests and repo tooling.

## [2.0.0]

### Added
- Laravel 13 support (PHP 8.3+, Laravel 12 or 13).
- Duplicate query and too-many-queries-per-request detectors.
- Source `file:line` captured for every query.
- Test assertions: `assertNoNPlusOneQueries()`, `assertMaxQueries()`, `assertNoDuplicateQueries()`, `assertNoSlowQueries()`.
- `DbMonitor::profile()` to measure any block of code.
- `db:report --json` and `--fail-on=critical` for CI.
- `db:fix --dry-run`; `db:fix` skips indexes that already exist.
- Queue job monitoring, request sampling, auto-registered middleware.
- Throttled multi-channel notifications and a `FindingRecorded` event.
- Custom detectors.

### Changed
- Analysis runs in `terminate()`, after the response is sent.
- Dropped Laravel 10/11 — stay on `^1.0` for those.

## [1.0.0]

- Initial release: slow query, N+1 and missing index detection, `db:report`, `db:analyze`, `db:fix`, `db:clear`.

[Unreleased]: https://github.com/benjdiasaad/laravel-db-monitor/compare/v2.2.0...HEAD
[2.2.0]: https://github.com/benjdiasaad/laravel-db-monitor/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/benjdiasaad/laravel-db-monitor/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/benjdiasaad/laravel-db-monitor/compare/v1.0.0...v2.0.0
[1.0.0]: https://github.com/benjdiasaad/laravel-db-monitor/releases/tag/v1.0.0
