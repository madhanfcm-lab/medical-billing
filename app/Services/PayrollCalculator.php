<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\PayrollCalcType;
use App\Enums\PayrollComponentKind;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\PayrollEntryLine;
use App\Models\PayrollStructure;
use Illuminate\Support\Carbon;

/**
 * Pure payroll arithmetic: attendance rules and the salary structure in, a breakdown out. Nothing is saved here.
 *
 * Rules (documented in docs/phase-8-payroll.md):
 *  - The salary month is its calendar days. Days before the joining date are not payable.
 *  - present = full day, half day = half a day, leave = paid (config), absent = unpaid, no record = paid (config).
 *  - payable days / month days is the proration factor; all money is integer paise, rounded half up.
 *  - Basic is prorated. A fixed line is prorated only if its "prorate" flag is set; a percentage line is a % of the earned (prorated) basic.
 *  - No statutory deduction (PF / ESI / TDS ...) is ever computed: only lines the clinic put in the structure.
 */
class PayrollCalculator
{
    /**
     * @return array{
     *   period_days: int, payable_window_days: int, present_days: int, half_days: int, leave_days: int, absent_days: int, unmarked_days: int,
     *   payable_days: string, basic_salary: string, earned_basic: string, total_earnings: string, total_deductions: string, net_pay: string,
     *   lines: list<array{source: string, name: string, kind: string, calc_type: string, rate: string, amount: string, sort: int}>
     * }
     */
    public function calculate(Employee $employee, Carbon $month, PayrollStructure $structure): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $periodDays = $start->daysInMonth;

        $windowStart = $employee->joining_date && $employee->joining_date->gt($start) ? $employee->joining_date->copy()->startOfDay() : $start;
        $windowDays = $windowStart->gt($end) ? 0 : (int) $windowStart->diffInDays($end) + 1;

        $counts = array_fill_keys(array_column(AttendanceStatus::cases(), 'value'), 0);
        if ($windowDays > 0) {
            Attendance::query()->where('employee_id', $employee->id)
                ->whereBetween('attendance_date', [$windowStart->toDateString(), $end->toDateString()])
                ->get(['status'])
                ->each(function (Attendance $a) use (&$counts) {
                    $counts[$a->status->value]++;
                });
        }
        $recorded = array_sum($counts);
        $unmarked = max(0, $windowDays - $recorded);

        // half-day units: a day is 2 units, a half day loses 1
        $lostUnits = 2 * $counts[AttendanceStatus::Absent->value] + $counts[AttendanceStatus::HalfDay->value];
        if (! config('payroll.leave_is_paid', true)) {
            $lostUnits += 2 * $counts[AttendanceStatus::Leave->value];
        }
        if (! config('payroll.unmarked_days_paid', true)) {
            $lostUnits += 2 * $unmarked;
        }
        $payableUnits = max(0, 2 * $windowDays - $lostUnits);
        $periodUnits = 2 * $periodDays;

        $basic = to_paise($structure->basic_salary);
        $earnedBasic = $this->roundDiv($basic * $payableUnits, $periodUnits);

        $lines = [];
        $earnings = $earnedBasic;
        $deductions = 0;
        foreach ($structure->lines as $i => $line) {
            if ($line->calc_type === PayrollCalcType::PercentOfBasic) {
                $amount = $this->roundDiv($earnedBasic * to_paise($line->value), 10000);   // value is a percentage: 12.50 => 1250 / 10000 of paise
            } else {
                $fixed = to_paise($line->value);
                $amount = $line->prorate ? $this->roundDiv($fixed * $payableUnits, $periodUnits) : $fixed;
            }
            $line->kind === PayrollComponentKind::Earning ? $earnings += $amount : $deductions += $amount;
            $lines[] = [
                'source' => PayrollEntryLine::SOURCE_STRUCTURE, 'name' => $line->name, 'kind' => $line->kind->value,
                'calc_type' => $line->calc_type->value, 'rate' => (string) $line->value, 'amount' => from_paise($amount), 'sort' => ($i + 1) * 10,
            ];
        }

        return [
            'period_days' => $periodDays,
            'payable_window_days' => $windowDays,
            'present_days' => $counts[AttendanceStatus::Present->value],
            'half_days' => $counts[AttendanceStatus::HalfDay->value],
            'leave_days' => $counts[AttendanceStatus::Leave->value],
            'absent_days' => $counts[AttendanceStatus::Absent->value],
            'unmarked_days' => $unmarked,
            'payable_days' => number_format($payableUnits / 2, 1, '.', ''),
            'basic_salary' => from_paise($basic),
            'earned_basic' => from_paise($earnedBasic),
            'total_earnings' => from_paise($earnings),
            'total_deductions' => from_paise($deductions),
            'net_pay' => from_paise($earnings - $deductions),
            'lines' => $lines,
        ];
    }

    /** Integer division rounded half up (all values non-negative). */
    private function roundDiv(int $numerator, int $denominator): int
    {
        return intdiv(2 * $numerator + $denominator, 2 * $denominator);
    }
}
