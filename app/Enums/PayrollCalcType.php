<?php

namespace App\Enums;

enum PayrollCalcType: string
{
    case Fixed = 'fixed';
    case PercentOfBasic = 'percent_of_basic';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => __('Fixed amount'),
            self::PercentOfBasic => __('% of basic'),
        };
    }
}
