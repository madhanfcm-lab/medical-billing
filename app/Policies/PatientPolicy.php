<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class PatientPolicy
{
    public function view(User $user, Patient $patient): bool
    {
        return $user->can('patients.view')
            && Patient::query()->visibleTo($user)->whereKey($patient->getKey())->exists();
    }

    // ───────── Medical records (Phase 4). All of them also require that the user may see the patient at all. ─────────

    /** History, conditions, medications, notes, prescriptions and the clinical part of the timeline. */
    public function viewRecords(User $user, Patient $patient): bool
    {
        return $user->can('records.view') && $this->view($user, $patient);
    }

    /** Add and change history, conditions, medications and clinical notes. */
    public function manageRecords(User $user, Patient $patient): bool
    {
        return $user->can('records.manage') && $this->view($user, $patient);
    }

    public function managePrescriptions(User $user, Patient $patient): bool
    {
        return $user->can('prescriptions.manage') && $this->view($user, $patient);
    }

    /** See, upload and download the patient's documents. */
    public function viewDocuments(User $user, Patient $patient): bool
    {
        return $user->can('records.documents') && $this->view($user, $patient);
    }

    /** Clinical notes, prescriptions and documents are changed or removed only by the person who wrote them, or an admin. */
    public function modifyRecord(User $user, Patient $patient, Model $record): bool
    {
        return (int) $record->patient_id === (int) $patient->id
            && ($user->hasRole('admin') || ($record->created_by !== null && (int) $record->created_by === (int) $user->id));
    }

    // ───────── Investigations (Phase D): each also requires that the user may see the patient at all. ─────────

    public function viewInvestigations(User $user, Patient $patient): bool
    {
        return $user->can('investigations.view') && $this->view($user, $patient);
    }

    public function requestInvestigations(User $user, Patient $patient): bool
    {
        return $user->can('investigations.request') && $this->view($user, $patient);
    }

    public function resultInvestigations(User $user, Patient $patient): bool
    {
        return $user->can('investigations.result') && $this->view($user, $patient);
    }

    public function billInvestigations(User $user, Patient $patient): bool
    {
        return $user->can('investigations.bill') && $this->view($user, $patient);
    }

    // ───────── Care plans: each also requires that the user may see the patient at all. ─────────

    public function viewCarePlans(User $user, Patient $patient): bool
    {
        return $user->can('care_plans.view') && $this->view($user, $patient);
    }

    public function manageCarePlans(User $user, Patient $patient): bool
    {
        return $user->can('care_plans.manage') && $this->view($user, $patient);
    }

    public function billCarePlans(User $user, Patient $patient): bool
    {
        return $user->can('care_plans.bill') && $this->view($user, $patient);
    }
}
