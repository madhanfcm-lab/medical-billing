<?php

namespace App\Models\Concerns;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Shared by every medical-record row (Phase 4): kept inside the patient's branch and clinic, remembers who wrote it,
 * and leaves an audit trail. Rows are soft-deleted where they have SoftDeletes; clinical history is never hard-deleted.
 *
 * patient_id, branch_id and organization_id are deliberately not mass-assignable: the service sets them from the patient.
 */
trait IsPatientRecord
{
    use Auditable, BelongsToBranch, TracksUser;

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    /** Put this record in the patient's own clinic and branch (never the signed-in user's "current" one). */
    public function belongToPatient(Patient $patient): static
    {
        $this->patient_id = $patient->id;
        $this->branch_id = $patient->branch_id;
        $this->organization_id = $patient->organization_id;

        return $this;
    }
}
