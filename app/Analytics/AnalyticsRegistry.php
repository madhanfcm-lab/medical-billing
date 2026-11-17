<?php

namespace App\Analytics;

use App\Contracts\AnalyticsContributor;

/**
 * Finds the modules that add sections to the financial dashboard: every file in config/analytics_modules/ returns a
 * list of AnalyticsContributor class names (same drop-in pattern as config/report_modules/).
 */
final class AnalyticsRegistry
{
    /** @var list<class-string<AnalyticsContributor>> added at runtime (used by tests and by providers) */
    private static array $extra = [];

    /** Add a contributor without a config file (a service provider may call this). */
    public static function register(string $class): void
    {
        self::$extra[] = $class;
    }

    public static function flush(): void
    {
        self::$extra = [];
    }

    /** @return list<AnalyticsContributor> */
    public static function contributors(): array
    {
        $classes = self::$extra;
        foreach (glob(config_path('analytics_modules/*.php')) ?: [] as $file) {
            array_push($classes, ...(array) require $file);
        }

        $seen = [];
        foreach (array_unique($classes) as $class) {
            $contributor = app($class);
            if (! $contributor instanceof AnalyticsContributor) {
                throw new \LogicException($class.' must implement '.AnalyticsContributor::class.'.');
            }
            $seen[$contributor->key()] = $contributor;
        }

        return array_values($seen);
    }
}
