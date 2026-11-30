<?php

namespace App\Enums;

enum DocumentCategory: string
{
    case LabReport = 'lab_report';
    case Imaging = 'imaging';
    case Referral = 'referral';
    case Consent = 'consent';
    // Specialty documents (used by the eye, skin, ENT, antenatal and procedure screens; any clinic may also file under them)
    case ClinicalPhoto = 'clinical_photo';
    case EyeReport = 'eye_report';
    case Audiometry = 'audiometry';
    case Ultrasound = 'ultrasound';
    case ProcedureNote = 'procedure_note';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::LabReport => __('Lab report'),
            self::Imaging => __('X-ray / imaging'),
            self::Referral => __('Referral letter'),
            self::Consent => __('Consent form'),
            self::ClinicalPhoto => __('Clinical photo'),
            self::EyeReport => __('Eye report (OCT, field test)'),
            self::Audiometry => __('Hearing test (audiogram)'),
            self::Ultrasound => __('Ultrasound report'),
            self::ProcedureNote => __('Procedure note'),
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
            self::ClinicalPhoto => 'bg-warning text-dark',
            self::EyeReport, self::Audiometry, self::Ultrasound => 'bg-primary',
            self::ProcedureNote => 'bg-secondary',
            self::Other => 'bg-light text-dark',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
