<?php

namespace App\Models;

use App\Enums\ClinicalNoteType;
use App\Models\Concerns\IsPatientRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Doctor observation, visit note, clinical note or diagnosis, optionally attached to a visit. */
class PatientClinicalNote extends Model
{
    use IsPatientRecord, SoftDeletes;

    protected $fillable = ['visit_id', 'doctor_id', 'type', 'title', 'body', 'noted_on'];

    protected function casts(): array
    {
        return ['type' => ClinicalNoteType::class, 'noted_on' => 'date:Y-m-d'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed();
    }

    public function auditLabel(): string
    {
        return $this->type->label().($this->title ? ': '.$this->title : '');
    }
}
