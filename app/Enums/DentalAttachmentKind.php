<?php

namespace App\Enums;

enum DentalAttachmentKind: string
{
    case Xray = 'xray';
    case Before = 'before';
    case After = 'after';
    case Photo = 'photo';
    case Consent = 'consent';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Xray => __('X-ray'),
            self::Before => __('Before photo'),
            self::After => __('After photo'),
            self::Photo => __('Clinical photo'),
            self::Consent => __('Consent'),
            self::Other => __('Other document'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Xray => 'bi-radioactive',
            self::Before, self::After, self::Photo => 'bi-camera',
            self::Consent => 'bi-pen',
            self::Other => 'bi-file-earmark-medical',
        };
    }

    /** A consent can be recorded without a file (verbal, or paper kept elsewhere); everything else is a file. */
    public function fileRequired(): bool
    {
        return $this !== self::Consent;
    }
}
