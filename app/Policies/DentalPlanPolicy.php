<?php

namespace App\Policies;

use App\Models\DentalPlan;
use App\Models\Patient;
use App\Models\User;

/**
 * Record-level rules for everything dental. All of it hangs off a patient, so the rule is always "this permission AND this
 * patient is visible to you" (a doctor only reaches patients they have treated). Called as
 * $this->authorize('open', [DentalPlan::class, $patient]) from the controllers.
 */
class DentalPlanPolicy
{
    /** See the chart, plans, notes and prices of a patient. */
    public function open(User $user, Patient $patient): bool
    {
        return $user->can('dental.view') && $user->can('view', $patient);
    }

    /** Record findings, create and update plans, change status, add notes. */
    public function manage(User $user, Patient $patient): bool
    {
        return $user->can('dental.manage') && $user->can('view', $patient);
    }

    /** Raise a bill from procedures: the same right as creating any invoice. */
    public function bill(User $user, Patient $patient): bool
    {
        return $user->can('dental.view') && $user->can('invoices.create') && $user->can('view', $patient);
    }

    /** Open, upload or archive X-rays, photos and consents. */
    public function files(User $user, Patient $patient): bool
    {
        return $user->can('dental.files') && $user->can('view', $patient);
    }

    public function view(User $user, DentalPlan $plan): bool
    {
        return $this->open($user, $plan->patient);
    }
}
