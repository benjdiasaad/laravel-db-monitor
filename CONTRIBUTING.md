# Contributing

Thanks for helping! Bug reports, detector ideas and PRs are all welcome.

## Setup

```bash
git clone https://github.com/benjdiasaad/laravel-db-monitor.git
cd laravel-db-monitor
composer install
composer test      # Pest
composer format    # Laravel Pint
```

## Pull requests

- One change per PR, with a test that fails without it.
- Run `composer test` and `composer format` before pushing — CI checks both.
- Update `CHANGELOG.md` under **Unreleased**.
- New detector? Implement `Detectors\DetectorInterface`, add a config toggle under `detectors`, and document it in the README.

## Reporting bugs

Open an issue with your Laravel/PHP version, database driver, the query (or a minimal reproduction) and what you expected. For security issues, see [SECURITY.md](SECURITY.md).
