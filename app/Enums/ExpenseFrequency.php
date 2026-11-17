<?php

namespace App\Enums;

use Illuminate\Support\Carbon;

enum ExpenseFrequency: string
{
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case Yearly = 'yearly';

    public function label(): string
    {
        return __(ucfirst($this->value));
    }

    /** The date of occurrence number $n (0 = the start date). Counted from the start date so a 31st never drifts to the 28th. */
    public function occurrence(Carbon $start, int $n): Carbon
    {
        $start = $start->copy()->startOfDay();

        return match ($this) {
            self::Weekly => $start->addWeeks($n),
            self::Monthly => $start->addMonthsNoOverflow($n),
            self::Quarterly => $start->addMonthsNoOverflow(3 * $n),
            self::Yearly => $start->addYearsNoOverflow($n),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $f) => [$f->value => $f->label()])->all();
    }
}
