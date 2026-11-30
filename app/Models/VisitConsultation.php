<?php

namespace App\Models;

use App\Enums\ConsultationStatus;
use App\Enums\Specialty;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One specialty's consultation for one visit. The specialty-specific content is the JSON `data`, stamped with the template key and
 * version it was written under (see App\Services\Consultation\ConsultationTemplate). Draft until finalized.
 */
class VisitConsultation extends Model
{
    use Auditable, BelongsToBranch, TracksUser;

    protected $fillable = ['specialty', 'template_key', 'template_version', 'data', 'status', 'doctor_id'];

    protected function casts(): array
    {
        return [
            'data' => 'array', 'status' => ConsultationStatus::class, 'template_version' => 'integer',
            'finalized_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed();
    }

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    public function diagnoses(): HasMany
    {
        return $this->hasMany(ConsultationDiagnosis::class)->orderBy('position');
    }

    public function followUp(): BelongsTo
    {
        return $this->belongsTo(FollowUp::class);
    }

    public function specialtyEnum(): ?Specialty
    {
        return Specialty::tryFrom($this->specialty);
    }

    public function isFinal(): bool
    {
        return $this->status === ConsultationStatus::Final;
    }

    /** Stamp the clinic, branch and patient of the visit (never the signed-in user's current branch: "All branches" mode must not misfile). */
    public function belongToVisit(Visit $visit): static
    {
        $this->visit_id = $visit->id;
        $this->patient_id = $visit->patient_id;
        $this->doctor_id = $visit->doctor_id;
        $this->branch_id = $visit->branch_id;
        $this->organization_id = $visit->organization_id;
        $this->setRelation('visit', $visit);

        return $this;
    }

    public function auditLabel(): string
    {
        return ($this->specialtyEnum()?->label() ?? $this->specialty).' consultation of visit #'.$this->visit_id;
    }

    public function auditEvent(array $changes): string
    {
        if (array_key_exists('status', $changes)) {
            return $this->isFinal() ? 'finalized' : 'reopened';
        }

        return 'updated';
    }
}
