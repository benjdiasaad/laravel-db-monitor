<?php

namespace BenjdiaSaad\DbMonitor;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Str;

class QueryRecorder
{
    private array $queries = [];

    private array $profiles = [];

    private array $lazyLoads = [];

    private array $lazyLoadProfiles = [];

    private bool $paused = false;

    private bool $active = false;

    private ?string $requestId = null;

    private ?string $requestPath = null;

    private ?string $requestMethod = null;

    public function startRequest(): void
    {
        $this->start(request()?->path(), request()?->method());
    }

    /**
     * Begin a monitored scope (an HTTP request, a queued job, ...).
     */
    public function start(?string $path = null, ?string $method = null): void
    {
        $this->requestId = (string) Str::uuid();

        $this->requestPath = $path;

        $this->requestMethod = $method;

        $this->queries = [];

        $this->lazyLoads = [];

        $this->active = $this->shouldSample();

        LazyLoadingWatcher::install($this);
    }

    public function stop(): void
    {
        $this->active = false;
        $this->queries = [];
        $this->lazyLoads = [];
    }

    public function record(QueryExecuted $event): void
    {
        if ($this->paused || ! $this->isRecording() || $this->isIgnored($event->sql)) {
            return;
        }

        $query = [
            'sql' => $event->sql,
            'bindings' => $event->bindings,
            'duration_ms' => (int) round($event->time),
            'connection' => $event->connectionName,
            'request_id' => $this->requestId,
            'request_path' => $this->requestPath,
            'request_method' => $this->requestMethod,
            'location' => config('db-monitor.capture_location', true) ? $this->resolveLocation() : null,
        ];

        if ($this->active && config('db-monitor.enabled', true)) {
            $this->queries[] = $query;
        }

        foreach (array_keys($this->profiles) as $key) {
            $this->profiles[$key][] = $query;
        }
    }

    /**
     * Record an Eloquent relation that was lazy-loaded on a model that came
     * from a multi-row query: a guaranteed N+1.
     */
    public function recordLazyLoad(string $model, string $relation): void
    {
        if ($this->paused || ! $this->isRecording()) {
            return;
        }

        $lazyLoad = [
            'model' => $model,
            'relation' => $relation,
            'location' => config('db-monitor.capture_location', true) ? $this->resolveLocation() : null,
        ];

        if ($this->active && config('db-monitor.enabled', true)) {
            $this->lazyLoads[] = $lazyLoad;
        }

        foreach (array_keys($this->lazyLoadProfiles) as $key) {
            $this->lazyLoadProfiles[$key][] = $lazyLoad;
        }
    }

    /**
     * Run the callback and return every query it executed, whether or not
     * monitoring is enabled. Profiles can be nested.
     */
    public function profile(callable $callback): array
    {
        return $this->capture($callback)['queries'];
    }

    /**
     * Like profile(), but also returns the lazy loads the callback triggered.
     *
     * @return array{queries: array, lazy_loads: array}
     */
    public function capture(callable $callback): array
    {
        LazyLoadingWatcher::install($this);

        $this->profiles[] = [];
        $this->lazyLoadProfiles[] = [];

        try {
            $callback();
        } finally {
            $queries = array_pop($this->profiles);
            $lazyLoads = array_pop($this->lazyLoadProfiles);
        }

        return ['queries' => $queries, 'lazy_loads' => $lazyLoads];
    }

    /**
     * Run the callback without recording anything, e.g. the EXPLAIN and
     * schema queries the monitor runs itself.
     */
    public function withoutRecording(callable $callback): mixed
    {
        $paused = $this->paused;
        $this->paused = true;

        try {
            return $callback();
        } finally {
            $this->paused = $paused;
        }
    }

    public function isRecording(): bool
    {
        return ($this->active && config('db-monitor.enabled', true)) || $this->profiles !== [];
    }

    public function getQueries(): array
    {
        return $this->queries;
    }

    public function getRequestPath(): ?string
    {
        return $this->requestPath;
    }

    public function getLazyLoads(): array
    {
        return $this->lazyLoads;
    }

    public function flush(): void
    {
        $this->queries = [];
        $this->lazyLoads = [];
    }

    private function shouldSample(): bool
    {
        $rate = (float) config('db-monitor.sample_rate', 1.0);

        return $rate >= 1.0 || ($rate > 0 && mt_rand() / mt_getrandmax() < $rate);
    }

    private function isIgnored(string $sql): bool
    {
        if (str_contains($sql, 'db_monitor_')) {
            return true;
        }

        foreach (config('db-monitor.ignore_queries', []) as $pattern) {
            if (@preg_match($pattern, $sql) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Find the first stack frame that belongs to the application
     * (not the framework, vendor packages, or this package).
     */
    private function resolveLocation(): ?string
    {
        $basePath = rtrim(base_path(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $packagePath = __DIR__.DIRECTORY_SEPARATOR;

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 60) as $frame) {
            $file = $frame['file'] ?? null;

            if (! $file
                || str_contains($file, DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR)
                || str_starts_with($file, $packagePath)) {
                continue;
            }

            return Str::after($file, $basePath).':'.($frame['line'] ?? 0);
        }

        return null;
    }
}
