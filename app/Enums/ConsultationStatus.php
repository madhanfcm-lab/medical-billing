<?php

namespace App\Enums;

enum ConsultationStatus: string
{
    case Draft = 'draft';
    case Final = 'final';

    public function label(): string
    {
        return __(ucfirst($this->value));
    }

    public function badge(): string
    {
        return $this === self::Final ? 'badge-paid' : 'badge-partial';
    }
}
