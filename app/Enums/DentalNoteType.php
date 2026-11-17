<?php

namespace App\Enums;

enum DentalNoteType: string
{
    case Treatment = 'treatment';
    case Diagnosis = 'diagnosis';
    case Procedure = 'procedure';

    public function label(): string
    {
        return ucfirst($this->value).' note';
    }
}
