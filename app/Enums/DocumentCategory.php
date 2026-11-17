<?php

namespace App\Enums;

enum DocumentCategory: string
{
    case LabReport = 'lab_report';
    case Imaging = 'imaging';
    case Referral = 'referral';
    case Consent = 'consent';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::LabReport => __('Lab report'),
            self::Imaging => __('X-ray / imaging'),
            self::Referral => __('Referral letter'),
            self::Consent => __('Consent form'),
            self::Other => __('Other'),
        };
    }

    /** Bootstrap badge classes. */
    public function badge(): string
    {
        return match ($this) {
            self::LabReport => 'bg-info text-dark',
            self::Imaging => 'bg-primary',
            self::Referral => 'bg-secondary',
            self::Consent => 'bg-success',
            self::Other => 'bg-light text-dark',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
