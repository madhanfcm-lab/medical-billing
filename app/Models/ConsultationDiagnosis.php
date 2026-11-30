<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One diagnosis of a consultation: the primary one (position 0, copied from the template's "diagnosis" value) and any additional ones the
 * doctor lists, each with an optional code and notes. Kept as rows so a patient's diagnoses can be listed and searched.
 */
class ConsultationDiagnosis extends Model
{
    use BelongsToBranch;

    protected $fillable = ['position', 'is_primary', 'diagnosis', 'code', 'notes'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'position' => 'integer'];
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(VisitConsultation::class, 'visit_consultation_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
