<?php

namespace App\Services;

use App\Contracts\PatientTimelineSource;
use App\Models\CarePlan;
use App\Models\Patient;
use App\Support\CarePlanAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/** Care plans on the patient timeline, for people who may see care plans of this patient. Titles only: prices never appear here. */
class CarePlanTimelineSource implements PatientTimelineSource
{
    public function events(Patient $patient, int $limit): Collection
    {
        $user = Auth::user();
        if ($user === null || ! CarePlanAccess::available() || ! $user->can('viewCarePlans', $patient)) {
            return collect();
        }

        return CarePlan::query()->where('patient_id', $patient->id)->with('items')->latest('id')->limit($limit)->get()->map(function (CarePlan $p) use ($patient) {
            $live = $p->items->where('status', '!=', \App\Enums\CarePlanItemStatus::Cancelled);

            return PatientTimeline::makeEvent('care_plan', $p->created_at, $p->created_at, 'Care plan: '.$p->title, $live->where('status', \App\Enums\CarePlanItemStatus::Done)->count().' of '.$live->count().' procedures done',
                null, 'primary', 'bi-card-checklist', route('care-plans.show', [$patient, $p]), ['label' => $p->status->label(), 'class' => $p->status->badge()]);
        });
    }
}
