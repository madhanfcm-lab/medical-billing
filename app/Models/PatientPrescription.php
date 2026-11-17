<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A prescription: a header plus its medicine lines. It is not auditable through the model events because the lines change
 * together with the header; PatientRecordService writes one audit entry per change that includes the lines.
 */
class PatientPrescription extends Model
{
    use BelongsToBranch, SoftDeletes, TracksUser;

    protected $fillable = ['visit_id', 'doctor_id', 'prescribed_on', 'diagnosis', 'advice'];

    protected function casts(): array
    {
        return ['prescribed_on' => 'date:Y-m-d'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PatientPrescriptionItem::class)->orderBy('position');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed();
    }

    public function belongToPatient(Patient $patient): static
    {
        $this->patient_id = $patient->id;
        $this->branch_id = $patient->branch_id;
        $this->organization_id = $patient->organization_id;

        return $this;
    }

    public function auditLabel(): string
    {
        return 'prescription of '.format_date($this->prescribed_on);
    }

    /** The lines as plain arrays (for the audit trail and the edit form). */
    public function itemsSnapshot(): array
    {
        return $this->items->map(fn ($i) => $i->only(['drug', 'dosage', 'frequency', 'duration', 'instructions']))->all();
    }
}
