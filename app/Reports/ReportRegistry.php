<?php

namespace App\Reports;

/**
 * The list of reports. To add one: write a class extending AbstractReport and list it here, or (for a module) return its class names from a
 * file in config/report_modules/ (each file returns a list of Report class names), which this registry picks up automatically.
 */
final class ReportRegistry
{
    private const REPORTS = [
        DailyCollectionReport::class,
        InvoiceReport::class,
        OutstandingDuesReport::class,
        EmiReport::class,
        FollowUpReport::class,
        DoctorRevenueReport::class,
        AttendanceReport::class,
        SalaryReport::class,
    ];

    /** @return array<string, Report> keyed by slug */
    public static function all(): array
    {
        $reports = [];
        $classes = self::REPORTS;
        foreach (glob(config_path('report_modules/*.php')) ?: [] as $file) {
            array_push($classes, ...(array) require $file);
        }

        foreach ($classes as $class) {
            $report = app($class);
            $reports[$report->key()] = $report;
        }

        return $reports;
    }

    public static function find(string $key): ?Report
    {
        return self::all()[$key] ?? null;
    }
}
