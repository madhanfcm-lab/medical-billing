<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\TherapyPlan;
use App\Models\User;

/** Therapy plans and their sessions: consultations.view / consultations.manage on a patient this person may see (doctors: patients they treat). */
class TherapyPlanPolicy
{
    public function view(User $user, TherapyPlan $plan): bool
    {
        return $user->can('consultations.view') && $this->sees($user, $plan->patient_id);
    }

    public function manage(User $user, TherapyPlan $plan): bool
    {
        return $user->can('consultations.manage') && $this->sees($user, $plan->patient_id);
    }

    private function sees(User $user, ?int $patientId): bool
    {
        return $patientId !== null && $user->can('patients.view') && Patient::query()->visibleTo($user)->whereKey($patientId)->exists();
    }
}
