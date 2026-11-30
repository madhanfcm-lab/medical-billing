<?php

namespace App\Services;

use App\Contracts\PatientTimelineSource;
use App\Models\InvestigationRequest;
use App\Models\Patient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/** Investigation requests on the patient timeline, for people who may see investigations of this patient. Titles name the tests; results are not copied here. */
class InvestigationTimelineSource implements PatientTimelineSource
{
    public function events(Patient $patient, int $limit): Collection
    {
        $user = Auth::user();
        if ($user === null || ! $user->can('viewInvestigations', $patient)) {
            return collect();
        }

        return InvestigationRequest::query()->where('patient_id', $patient->id)->with('items')->latest('requested_on')->latest('id')->limit($limit)->get()->map(function (InvestigationRequest $r) use ($patient) {
            $open = $r->items->filter(fn ($i) => $i->status->isOpen())->count();
            $resulted = $r->items->where('status', \App\Enums\InvestigationStatus::Resulted)->count();

            return PatientTimeline::makeEvent('investigation', $r->requested_on, $r->created_at, 'Investigations: '.$r->items->pluck('name')->take(4)->implode(', ').($r->items->count() > 4 ? '…' : ''),
                $resulted.' of '.$r->items->count().' resulted', null, 'info', 'bi-clipboard2-pulse', route('investigations.patient', $patient),
                $open > 0 ? ['label' => $open.' pending', 'class' => 'bg-warning text-dark'] : ['label' => 'Complete', 'class' => 'bg-success']);
        });
    }
}
