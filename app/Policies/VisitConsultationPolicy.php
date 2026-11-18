<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VisitConsultation;

/**
 * Consultations follow the visit they belong to: consultations.view / consultations.manage plus VisitPolicy (a doctor only reaches their
 * own visits; the branch and clinic scopes already hide other branches and other clinics from route binding).
 * Callers build a not-yet-saved VisitConsultation with its visit (belongToVisit) to ask "may this person start one?".
 */
class VisitConsultationPolicy
{
    public function view(User $user, VisitConsultation $consultation): bool
    {
        return $user->can('consultations.view') && $consultation->visit !== null && $user->can('view', $consultation->visit);
    }

    public function manage(User $user, VisitConsultation $consultation): bool
    {
        return $user->can('consultations.manage') && $consultation->visit !== null && $user->can('update', $consultation->visit);
    }

    /** A final consultation is reopened by an admin or by the person who finalized it. */
    public function reopen(User $user, VisitConsultation $consultation): bool
    {
        return $this->manage($user, $consultation)
            && ($user->hasRole('admin') || ($consultation->finalized_by !== null && (int) $consultation->finalized_by === (int) $user->id));
    }
}
