<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * The reporting window of a GST report. Indian financial year: 1 April to 31 March, named by its starting year (FY 2026-27 starts 2026-04-01).
 * Either a custom from/to range, or a financial year with an optional single month of it.
 */
final class GstPeriod
{
    public function __construct(
        public readonly Carbon $from,
        public readonly Carbon $to,
        public readonly int $fy,
        public readonly ?int $month,
        public readonly bool $custom,
    ) {}

    public static function financialYearOf(Carbon $date): int
    {
        return $date->month >= 4 ? $date->year : $date->year - 1;
    }

    public static function fyLabel(int $fy): string
    {
        return $fy.'-'.substr((string) ($fy + 1), -2);
    }

    /** @param  array{from?: ?string, to?: ?string, fy?: int|string|null, month?: int|string|null}  $input */
    public static function make(array $input): self
    {
        $fy = filled($input['fy'] ?? null) ? (int) $input['fy'] : self::financialYearOf(today());

        if (filled($input['from'] ?? null) || filled($input['to'] ?? null)) {
            $from = filled($input['from'] ?? null) ? Carbon::parse($input['from'])->startOfDay() : Carbon::create($fy, 4, 1)->startOfDay();
            $to = filled($input['to'] ?? null) ? Carbon::parse($input['to'])->startOfDay() : $from->copy()->addYear()->subDay();

            return new self($from, $to, self::financialYearOf($from), null, true);
        }

        $month = filled($input['month'] ?? null) ? (int) $input['month'] : null;
        if ($month !== null) {
            $from = Carbon::create($month >= 4 ? $fy : $fy + 1, $month, 1)->startOfDay();

            return new self($from, $from->copy()->endOfMonth()->startOfDay(), $fy, $month, false);
        }

        return new self(Carbon::create($fy, 4, 1)->startOfDay(), Carbon::create($fy + 1, 3, 31)->startOfDay(), $fy, null, false);
    }

    public function label(): string
    {
        if ($this->custom) {
            return format_date($this->from).' to '.format_date($this->to);
        }
        $fy = 'FY '.self::fyLabel($this->fy);

        return $this->month ? $this->from->format('F Y').' ('.$fy.')' : $fy.' ('.format_date($this->from).' to '.format_date($this->to).')';
    }

    /** @return list<string> every "Y-m" the period touches */
    public function months(): array
    {
        $months = [];
        for ($m = $this->from->copy()->startOfMonth(); $m->lte($this->to); $m->addMonthNoOverflow()) {
            $months[] = $m->format('Y-m');
        }

        return $months;
    }
}
