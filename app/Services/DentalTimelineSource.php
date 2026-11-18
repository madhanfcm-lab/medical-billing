<?php

namespace App\Services;

use App\Contracts\PatientTimelineSource;
use App\Models\DentalFinding;
use App\Models\DentalPlan;
use App\Models\DentalPlanItem;
use App\Models\Patient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/** Dental events on the patient timeline: plans started, procedures completed, findings recorded. Only for people who may see dental records. */
class DentalTimelineSource implements PatientTimelineSource
{
    public function events(Patient $patient, int $limit): Collection
    {
        // A clinic without the Dental specialty has no dental pages (they answer 404), so it must not list dental events with links to them.
        if (! Auth::user()?->can('dental.view') || ! app(SpecialtyService::class)->allowsCurrent('dental')) {
            return collect();
        }
        $url = route('dental.show', $patient);
        $events = collect();

        foreach (DentalPlan::where('patient_id', $patient->id)->latest('id')->limit($limit)->get() as $plan) {
            $events->push(PatientTimeline::makeEvent('dental', $plan->created_at, $plan->created_at, 'Dental plan: '.$plan->title, $plan->diagnosis, null, 'primary', 'bi-emoji-smile',
                route('dental.plans.show', [$patient, $plan]), ['label' => $plan->status->label(), 'class' => $plan->status->badge()]));
        }
        foreach (DentalPlanItem::where('patient_id', $patient->id)->where('status', 'completed')->latest('completed_on')->limit($limit)->get() as $item) {
            $teeth = $item->teeth ? ' · tooth '.implode(', ', $item->teeth) : '';
            $events->push(PatientTimeline::makeEvent('dental', $item->completed_on ?? $item->updated_at, $item->updated_at, 'Dental treatment done: '.$item->description, trim($teeth, ' ·'), null, 'success', 'bi-check2-circle', $url));
        }
        foreach (DentalFinding::where('patient_id', $patient->id)->active()->latest('recorded_on')->latest('id')->limit($limit)->get() as $f) {
            $events->push(PatientTimeline::makeEvent('dental', $f->recorded_on, $f->created_at, 'Tooth '.$f->tooth.': '.$f->condition->label(), $f->notes, null, 'warning', 'bi-clipboard2-pulse', $url));
        }

        return $events;
    }
}
