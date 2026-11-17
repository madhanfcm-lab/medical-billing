<?php

namespace App\Enums;

enum DentalPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Urgent = 'urgent';

    public function label(): string
    {
        return __(ucfirst($this->value));
    }

    public function badge(): string
    {
        return match ($this) {
            self::Low => 'bg-light text-dark border',
            self::Normal => 'bg-info text-dark',
            self::High => 'bg-warning text-dark',
            self::Urgent => 'bg-danger',
        };
    }
}
