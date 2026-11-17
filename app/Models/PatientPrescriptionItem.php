<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientPrescriptionItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['position', 'drug', 'dosage', 'frequency', 'duration', 'instructions'];

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(PatientPrescription::class, 'patient_prescription_id');
    }
}
