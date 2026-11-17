<?php

namespace App\Enums;

enum ConfirmationMode: string
{
    case Phone = 'phone';
    case WhatsApp = 'whatsapp';
    case Sms = 'sms';
    case InPerson = 'in_person';

    public function label(): string
    {
        return match ($this) {
            self::Phone => __('Phone call'),
            self::WhatsApp => __('WhatsApp'),
            self::Sms => __('SMS'),
            self::InPerson => __('In person'),
        };
    }
}
