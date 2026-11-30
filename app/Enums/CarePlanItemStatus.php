<?php

namespace App\Enums;

enum CarePlanItemStatus: string
{
    case Planned = 'planned';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => __('Planned'),
            self::Done => __('Done'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Planned => 'bg-warning text-dark',
            self::Done => 'bg-success',
            self::Cancelled => 'bg-secondary',
        };
    }
}
