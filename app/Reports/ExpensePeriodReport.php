<?php

namespace App\Reports;

use Illuminate\Support\Carbon;

class ExpensePeriodReport extends ExpenseReport
{
    public function key(): string
    {
        return 'expenses-by-period';
    }

    public function title(): string
    {
        return 'Daily, Monthly and Annual Expenses';
    }

    public function description(): string
    {
        return 'Approved expenses per day, per month and per calendar year inside the period.';
    }

    public function run(ReportFilters $f, ?int $limit = null): ReportResult
    {
        $byDay = $this->expenses->byDay($f);
        $bucket = function (int $len, callable $label) use ($byDay) {
            $sum = [];
            foreach ($byDay as $day => $paise) {
                $k = substr($day, 0, $len);
                $sum[$k] = ($sum[$k] ?? 0) + $paise;
            }
            ksort($sum);

            return array_map(fn ($k, $p) => ['period' => $label($k), 'amount' => from_paise($p)], array_keys($sum), $sum);
        };
        $total = array_sum($byDay);
        $totals = fn (string $name) => ['period' => 'Total', 'amount' => from_paise($total)];
        $cols = [$this->col('period', 'Period'), $this->col('amount', 'Amount', 'money')];

        return $this->result(self::BASIS.'. Calendar years (Jan to Dec)', $f, [
            ReportResult::figure('Total approved expenses', from_paise($total), 'money'),
            ReportResult::figure('Days with expenses', count($byDay)),
        ], [
            new ReportSection('Daily', $cols, $bucket(10, fn ($k) => format_date($k)), $totals('d')),
            new ReportSection('Monthly', $cols, $bucket(7, fn ($k) => Carbon::parse($k.'-01')->format('M Y')), $totals('m')),
            new ReportSection('Annual', $cols, $bucket(4, fn ($k) => $k), $totals('y')),
        ]);
    }
}
