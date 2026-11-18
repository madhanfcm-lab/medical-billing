<?php

namespace App\Models;

use App\Enums\TherapyPlanStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A physiotherapy plan: a number of planned sessions for one patient, tracked session by session. */
class TherapyPlan extends Model
{
    use Auditable, BelongsToBranch, TracksUser;

    protected $fillable = ['visit_id', 'doctor_id', 'title', 'body_region', 'diagnosis', 'goals', 'planned_sessions', 'start_date', 'status'];

    protected function casts(): array
    {
        return ['status' => TherapyPlanStatus::class, 'start_date' => 'date:Y-m-d', 'planned_sessions' => 'integer'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed();
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TherapySession::class)->orderBy('session_no');
    }

    public function belongToPatient(Patient $patient): static
    {
        $this->patient_id = $patient->id;
        $this->branch_id = $patient->branch_id;
        $this->organization_id = $patient->organization_id;
        $this->setRelation('patient', $patient);

        return $this;
    }

    public function auditLabel(): string
    {
        return $this->title;
    }

    public function auditEvent(array $changes): string
    {
        return array_key_exists('status', $changes) ? 'status changed' : 'updated';
    }
}
