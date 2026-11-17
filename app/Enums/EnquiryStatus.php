<?php

namespace App\Enums;

enum EnquiryStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Booked = 'booked';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::New => __('New'),
            self::Contacted => __('Contacted'),
            self::Booked => __('Appointment booked'),
            self::Closed => __('Closed'),
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::New => 'bg-warning text-dark',
            self::Contacted => 'bg-info text-dark',
            self::Booked => 'badge-paid',
            self::Closed => 'badge-cancelled',
        };
    }

    /** Still needs someone to deal with it. */
    public function isOpen(): bool
    {
        return $this === self::New || $this === self::Contacted;
    }
}
