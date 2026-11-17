<?php

namespace App\Enums;

enum InventoryPurchaseStatus: string
{
    case Ordered = 'ordered';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Ordered => __('Awaiting delivery'),
            self::Received => __('Received'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Ordered => 'bg-warning text-dark',
            self::Received => 'bg-success',
            self::Cancelled => 'bg-secondary',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
