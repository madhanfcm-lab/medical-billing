<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Receptionist = 'receptionist';
    case Doctor = 'doctor';
    case Pharmacist = 'pharmacist';
    case LabTechnician = 'lab_technician';

    public function label(): string
    {
        return match ($this) {
            self::Admin => __('Admin'),
            self::Receptionist => __('Receptionist / Billing'),
            self::Doctor => __('Doctor'),
            self::Pharmacist => __('Pharmacist'),
            self::LabTechnician => __('Lab technician'),
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $r) => [$r->value => $r->label()])->all();
    }
}
