<?php

namespace App\Enums;

enum ClinicalNoteType: string
{
    case Observation = 'observation';
    case VisitNote = 'visit_note';
    case ClinicalNote = 'clinical_note';
    case Diagnosis = 'diagnosis';

    public function label(): string
    {
        return match ($this) {
            self::Observation => __('Doctor observation'),
            self::VisitNote => __('Visit note'),
            self::ClinicalNote => __('Clinical note'),
            self::Diagnosis => __('Diagnosis'),
        };
    }

    /** Bootstrap badge classes. */
    public function badge(): string
    {
        return match ($this) {
            self::Observation => 'bg-info text-dark',
            self::VisitNote => 'bg-primary',
            self::ClinicalNote => 'bg-secondary',
            self::Diagnosis => 'bg-danger',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
