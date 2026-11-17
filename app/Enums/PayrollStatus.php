<?php

namespace App\Enums;

/** draft -> reviewed -> approved -> paid; reversed is a terminal state reached only by an explicit, reasoned reversal. */
enum PayrollStatus: string
{
    case Draft = 'draft';
    case Reviewed = 'reviewed';
    case Approved = 'approved';
    case Paid = 'paid';
    case Reversed = 'reversed';

    public function label(): string
    {
        return __(ucfirst($this->value));
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'secondary',
            self::Reviewed => 'info',
            self::Approved => 'primary',
            self::Paid => 'success',
            self::Reversed => 'danger',
        };
    }

    /** Frozen: approved, paid or reversed. Only draft payroll can be recalculated or adjusted. */
    public function isLocked(): bool
    {
        return in_array($this, [self::Approved, self::Paid, self::Reversed], true);
    }

    /** Still the live payroll for its employee and month (blocks generating a second one). */
    public function isActive(): bool
    {
        return $this !== self::Reversed;
    }
}
