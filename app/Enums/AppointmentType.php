<?php

namespace App\Enums;

enum AppointmentType: string
{
    case Consultation = 'consultation';
    case FollowUp = 'follow_up';
    case Treatment = 'treatment';
    case Checkup = 'checkup';
    case Emergency = 'emergency';

    public function label(): string
    {
        return match ($this) {
            self::Consultation => __('Consultation'),
            self::FollowUp => __('Follow-up'),
            self::Treatment => __('Treatment'),
            self::Checkup => __('Check-up'),
            self::Emergency => __('Emergency'),
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $t) => [$t->value => $t->label()])->all();
    }
}
