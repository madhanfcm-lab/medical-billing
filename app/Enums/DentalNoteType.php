<?php

namespace App\Enums;

enum DentalNoteType: string
{
    case Treatment = 'treatment';
    case Diagnosis = 'diagnosis';
    case Procedure = 'procedure';

    public function label(): string
    {
        return __(ucfirst($this->value).' note');
    }
}
