<?php

namespace App\Enums;

enum AppointmentStatus: string
{
    case Scheduled = 'scheduled';
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case InConsultation = 'in_consultation';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => __('Awaiting confirmation'),
            self::Confirmed => __('Confirmed'),
            self::CheckedIn => __('Arrived'),
            self::InConsultation => __('In consultation'),
            self::Completed => __('Completed'),
            self::Cancelled => __('Cancelled'),
            self::NoShow => __('No-show'),
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Scheduled => 'badge-partial',
            self::Confirmed => 'badge-paid',
            self::CheckedIn => 'bg-primary',
            self::InConsultation => 'bg-warning text-dark',
            self::Completed => 'bg-success',
            self::Cancelled => 'badge-cancelled',
            self::NoShow => 'badge-unpaid',
        };
    }

    /** The patient is in the building and not yet finished: waiting, or with the doctor. */
    public function isArrived(): bool
    {
        return $this === self::CheckedIn || $this === self::InConsultation;
    }

    /** @return list<string> */
    public static function arrivedValues(): array
    {
        return [self::CheckedIn->value, self::InConsultation->value];
    }

    /** Still to happen: can be confirmed, moved, cancelled or checked in. */
    public function isOpen(): bool
    {
        return $this === self::Scheduled || $this === self::Confirmed;
    }

    /** The colour used for this status on the calendar (one place, so the legend and the events always agree). */
    public function color(): string
    {
        return match ($this) {
            self::Scheduled => '#f59f00',
            self::Confirmed => '#2f9e44',
            self::CheckedIn => '#1c7ed6',
            self::InConsultation => '#7048e8',
            self::Completed => '#0b7285',
            self::Cancelled => '#868e96',
            self::NoShow => '#e03131',
        };
    }

    /** @return list<string> every status that still counts as "on the day's list" (not cancelled, not a no-show) */
    public static function onTheDayValues(): array
    {
        return [self::Scheduled->value, self::Confirmed->value, self::CheckedIn->value, self::InConsultation->value, self::Completed->value];
    }

    /** @return list<string> */
    public static function openValues(): array
    {
        return [self::Scheduled->value, self::Confirmed->value];
    }
}
