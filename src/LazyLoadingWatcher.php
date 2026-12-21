<?php

namespace BenjdiaSaad\DbMonitor;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use ReflectionProperty;

/**
 * Uses Eloquent's lazy-loading violation hook to see exactly which
 * Model::relation caused an N+1, without changing how the app behaves:
 *
 * - If the app does not prevent lazy loading, relations still load as before.
 * - If it does, its own handler (or the default exception) still runs.
 */
class LazyLoadingWatcher
{
    private static bool $installed = false;

    public static function install(QueryRecorder $recorder): void
    {
        if (self::$installed || ! config('db-monitor.detect_lazy_loading', true)) {
            return;
        }

        self::$installed = true;

        $appPrevents = Model::preventsLazyLoading();
        $previous = self::currentCallback();

        Model::preventLazyLoading();

        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation, ?LazyLoadingViolationException $exception = null) use ($recorder, $appPrevents, $previous) {
            $recorder->recordLazyLoad($model::class, $relation);

            if (! $appPrevents) {
                return null;
            }

            if ($previous) {
                return $previous($model, $relation, $exception);
            }

            // Laravel's default behaviour when no handler is set.
            if ($model->exists && ! $model->wasRecentlyCreated) {
                throw $exception ?? new LazyLoadingViolationException($model, $relation);
            }

            return null;
        });
    }

    /**
     * For tests: restore Eloquent's defaults so the next install() starts clean.
     */
    public static function reset(): void
    {
        self::$installed = false;

        Model::preventLazyLoading(false);
        Model::handleLazyLoadingViolationUsing(null);
    }

    private static function currentCallback(): ?callable
    {
        $property = new ReflectionProperty(Model::class, 'lazyLoadingViolationCallback');

        return $property->getValue();
    }
}
