<?php

namespace App\Enums;

/** The clinical specialties a clinic (organization) can be set up for. The registry (labels, depth) lives in config/specialties.php. */
enum Specialty: string
{
    case GeneralMedicine = 'general_medicine';
    case Dental = 'dental';
    case Physiotherapy = 'physiotherapy';
    case EyeCare = 'eye_care';
    case Dermatology = 'dermatology';
    case Ent = 'ent';
    case Orthopaedics = 'orthopaedics';
    case Paediatrics = 'paediatrics';
    case Gynaecology = 'gynaecology';
    case Custom = 'custom';

    public function label(): string
    {
        return (string) config("specialties.registry.{$this->value}.label", $this->value);
    }

    /** What is honestly implemented for this specialty ("Full module", "Structured template", ...). */
    public function level(): string
    {
        return (string) config("specialties.registry.{$this->value}.level", '');
    }

    /** A legacy module existed before specialties did: organizations that have not been reviewed keep it. */
    public function isLegacy(): bool
    {
        return in_array($this->value, (array) config('specialties.legacy', []), true);
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
