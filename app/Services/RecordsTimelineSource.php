<?php

namespace App\Services;

use App\Contracts\PatientTimelineSource;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientClinicalNote;
use App\Models\PatientCondition;
use App\Models\PatientDocument;
use App\Models\PatientMedicalProfile;
use App\Models\PatientMedication;
use App\Models\PatientPrescription;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Phase 4's part of the patient timeline: registration and appointments (for anyone who can already see them), and the clinical
 * entries (history, conditions, medications, notes, prescriptions, documents) only for people allowed to read medical records.
 * Titles name the kind of entry, never the clinical text, so the timeline stays a short overview.
 */
class RecordsTimelineSource implements PatientTimelineSource
{
    public function events(Patient $patient, int $limit): Collection
    {
        $user = Auth::user();
        $events = collect();

        $events->push(PatientTimeline::makeEvent('registration', $patient->created_at, $patient->created_at, 'Registered as '.$patient->uhid, null, null, 'secondary', 'bi-person-plus', null));

        if ($user === null) {
            return $events;
        }

        if ($user->can('appointments.view')) {
            $appointments = Appointment::query()->visibleTo($user)->where('patient_id', $patient->id)->with('doctor:id,name')
                ->latest('appointment_date')->latest('id')->limit($limit)->get();
            foreach ($appointments as $a) {
                $events->push(PatientTimeline::makeEvent('appointment', $a->appointment_date, $a->created_at,
                    'Appointment '.$a->time_label.($a->doctor ? ' · '.$a->doctor->name : ''), $a->reason, null, 'info', 'bi-calendar-event',
                    route('appointments.show', $a), ['label' => $a->status->label(), 'class' => $a->status->badge()]));
            }
        }

        if ($user->can('viewRecords', $patient)) {
            $this->clinical($events, $patient, $limit);
        }
        if ($user->can('viewDocuments', $patient)) {
            $docs = PatientDocument::query()->where('patient_id', $patient->id)->latest('id')->limit($limit)->get();
            foreach ($docs as $d) {
                $events->push(PatientTimeline::makeEvent('document', $d->document_date ?? $d->created_at, $d->created_at,
                    'Document added: '.$d->title, null, null, 'secondary', 'bi-paperclip', route('records.documents.show', [$patient, $d]), ['label' => $d->category->label(), 'class' => $d->category->badge()]));
            }
        }

        return $events;
    }

    private function clinical(Collection $events, Patient $patient, int $limit): void
    {
        $url = route('records.index', $patient);

        $profile = PatientMedicalProfile::query()->where('patient_id', $patient->id)->first();
        if ($profile) {
            $events->push(PatientTimeline::makeEvent('history', $profile->updated_at, $profile->updated_at, 'Medical history updated', null, null, 'primary', 'bi-journal-medical', $url));
        }

        foreach (PatientCondition::query()->where('patient_id', $patient->id)->latest('id')->limit($limit)->get() as $c) {
            $events->push(PatientTimeline::makeEvent('history', $c->diagnosed_on ?? $c->created_at, $c->created_at, 'Condition recorded: '.$c->name, null, null, 'primary', 'bi-heart-pulse', $url,
                ['label' => $c->status->label(), 'class' => $c->status->badge()]));
        }

        foreach (PatientMedication::query()->where('patient_id', $patient->id)->latest('id')->limit($limit)->get() as $m) {
            $events->push(PatientTimeline::makeEvent('history', $m->started_on ?? $m->created_at, $m->created_at, 'Medication recorded: '.$m->name, trim(($m->dosage ?? '').' '.($m->frequency ?? '')) ?: null, null, 'primary', 'bi-capsule', $url));
        }

        foreach (PatientClinicalNote::query()->where('patient_id', $patient->id)->with('doctor:id,name')->latest('noted_on')->latest('id')->limit($limit)->get() as $n) {
            $events->push(PatientTimeline::makeEvent('note', $n->noted_on, $n->created_at, $n->type->label().($n->title ? ': '.$n->title : ''), $n->doctor?->name, null, 'info', 'bi-file-earmark-medical', $url,
                ['label' => $n->type->label(), 'class' => $n->type->badge()]));
        }

        foreach (PatientPrescription::query()->where('patient_id', $patient->id)->with('doctor:id,name')->withCount('items')->latest('prescribed_on')->latest('id')->limit($limit)->get() as $p) {
            $events->push(PatientTimeline::makeEvent('prescription', $p->prescribed_on, $p->created_at, 'Prescription · '.$p->items_count.' '.($p->items_count === 1 ? 'medicine' : 'medicines').($p->isFinal() ? '' : ' ('.strtolower($p->statusLabel()).')'), $p->doctor?->name, null, 'success', 'bi-prescription2',
                route('records.prescriptions.print', [$patient, $p])));
        }
    }
}
