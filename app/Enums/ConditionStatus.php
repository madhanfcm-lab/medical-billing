<?php

namespace App\Enums;

enum ConditionStatus: string
{
    case Active = 'active';
    case Chronic = 'chronic';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Chronic => __('Chronic / long-term'),
            self::Resolved => __('Resolved'),
        };
    }

    /** Bootstrap badge classes. */
    public function badge(): string
    {
        return match ($this) {
            self::Active => 'bg-warning text-dark',
            self::Chronic => 'bg-danger',
            self::Resolved => 'bg-success',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
