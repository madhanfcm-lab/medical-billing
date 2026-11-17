<?php

namespace App\Models;

use App\Models\Concerns\IsPatientRecord;
use Illuminate\Database\Eloquent\Model;

/** The free-text medical history of one patient (one row per patient). Allergies live on patients.allergies. */
class PatientMedicalProfile extends Model
{
    use IsPatientRecord;

    protected $fillable = ['medical_history', 'surgical_history', 'family_history', 'notes'];

    public function auditLabel(): string
    {
        return 'medical history of '.($this->patient?->uhid ?? '#'.$this->patient_id);
    }
}
