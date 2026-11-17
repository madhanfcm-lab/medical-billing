<?php

namespace App\Enums;

/**
 * Status of a treatment-plan procedure (and, derived from them, of the plan).
 * Pending = proposed, not yet approved by the patient. Planned = approved and waiting. Billing needs Planned or later.
 */
enum DentalStatus: string
{
    case Pending = 'pending';
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending approval'),
            self::Planned => __('Planned'),
            self::InProgress => __('In progress'),
            self::Completed => __('Completed'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Pending => 'bg-secondary',
            self::Planned => 'bg-primary',
            self::InProgress => 'bg-warning text-dark',
            self::Completed => 'bg-success',
            self::Cancelled => 'bg-dark',
        };
    }

    /** Still to be done (not finished, not cancelled). */
    public function isOpen(): bool
    {
        return in_array($this, [self::Pending, self::Planned, self::InProgress], true);
    }

    /** Approved by the patient, so it may be billed. */
    public function isBillable(): bool
    {
        return in_array($this, [self::Planned, self::InProgress, self::Completed], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
