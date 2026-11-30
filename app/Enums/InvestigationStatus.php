<?php

namespace App\Enums;

enum InvestigationStatus: string
{
    case Requested = 'requested';
    case InProgress = 'in_progress';
    case Resulted = 'resulted';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Requested => __('Requested'),
            self::InProgress => __('In progress'),
            self::Resulted => __('Resulted'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Requested => 'bg-warning text-dark',
            self::InProgress => 'bg-info text-dark',
            self::Resulted => 'bg-success',
            self::Cancelled => 'bg-secondary',
        };
    }

    /** Still waiting for a result (can be progressed, resulted or cancelled). */
    public function isOpen(): bool
    {
        return $this === self::Requested || $this === self::InProgress;
    }
}
