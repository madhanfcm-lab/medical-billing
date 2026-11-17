<?php

namespace App\Models;

use App\Models\Concerns\IsPatientRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A medicine the patient takes (or took) regularly, as reported to the clinic. Not a prescription. */
class PatientMedication extends Model
{
    use IsPatientRecord, SoftDeletes;

    protected $fillable = ['name', 'dosage', 'frequency', 'started_on', 'stopped_on', 'is_current', 'notes'];

    protected function casts(): array
    {
        return ['started_on' => 'date:Y-m-d', 'stopped_on' => 'date:Y-m-d', 'is_current' => 'boolean'];
    }

    public function scopeCurrent(Builder $q): Builder
    {
        return $q->where('is_current', true);
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
