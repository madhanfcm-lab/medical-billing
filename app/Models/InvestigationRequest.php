<?php

namespace App\Models;

use App\Models\Concerns\IsPatientRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A doctor's request for one or more tests for a patient. Kept in the patient's own clinic and branch. Never deleted; tests are cancelled, not removed. */
class InvestigationRequest extends Model
{
    use IsPatientRecord;

    protected $fillable = ['visit_id', 'doctor_id', 'requested_on', 'clinical_notes'];

    protected function casts(): array
    {
        return ['requested_on' => 'date:Y-m-d'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvestigationItem::class)->orderBy('id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed()->withDefault(['name' => '—']);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function auditMasked(): array
    {
        return ['clinical_notes'];
    }

    public function auditLabel(): string
    {
        return 'investigation request of '.format_date($this->requested_on);
    }
}
