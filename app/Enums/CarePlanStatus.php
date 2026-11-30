<?php

namespace App\Enums;

enum CarePlanStatus: string
{
    case Proposed = 'proposed';
    case Accepted = 'accepted';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Proposed => __('Proposed'),
            self::Accepted => __('Accepted by patient'),
            self::InProgress => __('In progress'),
            self::Completed => __('Completed'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Proposed => 'bg-warning text-dark',
            self::Accepted => 'bg-info text-dark',
            self::InProgress => 'bg-primary',
            self::Completed => 'bg-success',
            self::Cancelled => 'bg-secondary',
        };
    }

    /** A plan whose lines can still change. */
    public function isOpen(): bool
    {
        return in_array($this, [self::Proposed, self::Accepted, self::InProgress], true);
    }
}
