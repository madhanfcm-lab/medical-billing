<?php

namespace App\Analytics;

use Illuminate\Support\Carbon;

/**
 * The date filter of the financial dashboard. Turns a preset ("previous_month") or a custom range into concrete
 * inclusive calendar days in the clinic's timezone (config app.timezone, Asia/Kolkata): "today" is the clinic's today.
 */
final class AnalyticsPeriod
{
    public const PRESETS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        'last_7_days' => 'Last 7 days',
        'last_30_days' => 'Last 30 days',
        'this_month' => 'This month',
        'previous_month' => 'Previous month',
        'this_year' => 'This year',
        'custom' => 'Custom range',
    ];

    public const DEFAULT = 'this_month';

    /** Longest custom range the daily chart will draw. */
    public const MAX_DAYS = 366;

    private function __construct(
        public readonly string $preset,
        public readonly Carbon $from,
        public readonly Carbon $to,
    ) {}

    public static function resolve(?string $preset, ?string $from = null, ?string $to = null, ?Carbon $today = null): self
    {
        $today = ($today ?? today())->copy()->startOfDay();
        $preset = array_key_exists((string) $preset, self::PRESETS) ? (string) $preset : self::DEFAULT;

        if ($preset === 'custom') {
            if (blank($from) || blank($to)) {
                $preset = self::DEFAULT;
            } else {
                return new self('custom', Carbon::parse($from)->startOfDay(), Carbon::parse($to)->startOfDay());
            }
        }

        [$a, $b] = match ($preset) {
            'today' => [$today, $today],
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            'last_7_days' => [$today->copy()->subDays(6), $today],
            'last_30_days' => [$today->copy()->subDays(29), $today],
            'previous_month' => [
                $today->copy()->startOfMonth()->subMonthNoOverflow()->startOfMonth(),
                $today->copy()->startOfMonth()->subDay(),
            ],
            'this_year' => [$today->copy()->startOfYear(), $today],
            default => [$today->copy()->startOfMonth(), $today],
        };

        return new self($preset, $a, $b);
    }

    public function label(): string
    {
        return $this->from->equalTo($this->to) ? format_date($this->from) : format_date($this->from).' to '.format_date($this->to);
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }
}
