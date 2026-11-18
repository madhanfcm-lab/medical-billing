<?php

namespace App\Services\Consultation;

use App\Contracts\PatientTimelineSource;
use App\Enums\Specialty;
use App\Models\Patient;
use App\Models\TherapySession;
use App\Models\VisitConsultation;
use App\Services\PatientTimeline;
use App\Services\SpecialtyService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * The consultation module's part of the patient timeline: consultations and therapy sessions, only for people who may read them, and only
 * for specialties the clinic has (a module that is switched off shows nothing). Titles say what happened, never the clinical text.
 */
class ConsultationTimelineSource implements PatientTimelineSource
{
    public function events(Patient $patient, int $limit): Collection
    {
        $user = Auth::user();
        $events = collect();
        if ($user === null || ! $user->can('consultations.view')) {
            return $events;
        }
        $specialties = app(SpecialtyService::class);
        $doctorId = $user->hasRole('doctor') ? ($user->doctorProfile?->id ?? 0) : null;

        $consultations = VisitConsultation::query()->where('patient_id', $patient->id)->with(['visit:id,visit_date,doctor_id', 'doctor:id,name'])
            ->when($doctorId !== null, fn ($q) => $q->whereHas('visit', fn ($v) => $v->where('doctor_id', $doctorId)))
            ->latest('id')->limit($limit)->get();
        foreach ($consultations as $c) {
            $specialty = $c->specialtyEnum();
            if ($specialty === null || ! $specialties->allowsCurrent($specialty)) {
                continue;
            }
            $events->push(PatientTimeline::makeEvent('consultation', $c->visit?->visit_date ?? $c->created_at, $c->updated_at,
                $specialty->label().' consultation', $c->doctor?->name, null, 'primary', 'bi-clipboard2-heart',
                route('consultations.show', [$c->visit_id, $c->specialty]), ['label' => $c->status->label(), 'class' => $c->status->badge()]));
        }

        if ($specialties->allowsCurrent(Specialty::Physiotherapy) && $user->can('patients.view')) {
            $sessions = TherapySession::query()->where('patient_id', $patient->id)->with(['plan:id,title', 'doctor:id,name'])
                ->latest('session_date')->latest('id')->limit($limit)->get();
            foreach ($sessions as $s) {
                $events->push(PatientTimeline::makeEvent('therapy', $s->session_date, $s->created_at,
                    'Therapy session '.$s->session_no.($s->plan ? ' · '.$s->plan->title : ''), 'Pain '.$s->pain_before.' → '.$s->pain_after, null, 'success', 'bi-activity',
                    route('therapy.plans.show', [$patient, $s->therapy_plan_id])));
            }
        }

        return $events;
    }
}
