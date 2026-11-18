<?php

namespace App\Enums;

enum TherapyPlanStatus: string
{
    case Active = 'active';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __(ucfirst($this->value));
    }

    public function badge(): string
    {
        return match ($this) {
            self::Active => 'bg-primary',
            self::Completed => 'badge-paid',
            self::Cancelled => 'badge-cancelled',
        };
    }
}
