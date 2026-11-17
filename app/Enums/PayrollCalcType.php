<?php

namespace App\Enums;

enum PayrollCalcType: string
{
    case Fixed = 'fixed';
    case PercentOfBasic = 'percent_of_basic';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => 'Fixed amount',
            self::PercentOfBasic => '% of basic',
        };
    }
}
