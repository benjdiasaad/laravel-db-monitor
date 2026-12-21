# Changelog

All notable changes to `laravel-db-monitor` are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- `LICENSE.md`, contributing guide, security policy, issue and PR templates.
- Code style check (Laravel Pint) in CI.

### Changed
- Codebase formatted with Laravel Pint.
- Installed package no longer ships tests and repo tooling (`.gitattributes`).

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

[Unreleased]: https://github.com/benjdiasaad/laravel-db-monitor/compare/v2.0.0...HEAD
[2.0.0]: https://github.com/benjdiasaad/laravel-db-monitor/compare/v1.0.0...v2.0.0
[1.0.0]: https://github.com/benjdiasaad/laravel-db-monitor/releases/tag/v1.0.0
