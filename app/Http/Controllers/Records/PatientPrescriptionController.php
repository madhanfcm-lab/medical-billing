<?php

namespace App\Http\Controllers\Records;

use App\Http\Requests\Records\CorrectPrescriptionRequest;
use App\Http\Requests\Records\PrescriptionRequest;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientPrescription;
use App\Models\Visit;
use App\Services\PatientRecordService;
use App\Services\PrescriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Prescriptions of one patient: write a draft, finalize it, correct a final one (a new linked version), discard a draft, print.
 * Nothing here touches stock or billing: those are separate actions.
 */
class PatientPrescriptionController extends RecordsController
{
    public function __construct(PatientRecordService $records, private readonly PrescriptionService $prescriptions, private readonly \App\Services\PrescriptionTemplateService $templates)
    {
        parent::__construct($records);
    }

    public function create(Request $request, Patient $patient): View
    {
        $this->authorize('managePrescriptions', $patient);
        $visit = $request->filled('visit') ? Visit::query()->where('patient_id', $patient->id)->whereKey($request->query('visit'))->first() : null;
        $rx = new PatientPrescription(['prescribed_on' => today(), 'visit_id' => $visit?->id, 'doctor_id' => $request->user()->doctorProfile?->id ?? $visit?->doctor_id, 'diagnosis' => $visit?->diagnosis]);

        // "Start from a saved prescription" or "repeat the last one": only PRE-FILLS the form. Nothing is saved until the doctor reviews and saves.
        $prefill = null;
        if ($request->filled('template')) {
            $t = \App\Models\PrescriptionTemplate::query()->visibleTo($request->user())->find($request->integer('template'));
            if ($t !== null) {
                $prefill = ['items' => $this->templates->prefill((array) $t->items), 'diagnosis' => $t->diagnosis, 'advice' => $t->advice, 'source' => __('Started from your template ":v1". Check every line, then save.', ['v1' => $t->name])];
            }
        } elseif ($request->boolean('repeat') && ($last = $this->templates->lastIssued($patient)) !== null) {
            $prefill = $this->templates->fromPrescription($last) + ['source' => __('Copied from the prescription of :v1. Check every line (doses, duration, quantity), then save.', ['v1' => format_date($last->prescribed_on)])];
        }
        if ($prefill !== null) {
            $rx->diagnosis = $visit?->diagnosis ?: ($prefill['diagnosis'] ?? null);
            $rx->advice = $prefill['advice'] ?? null;
        }

        return $this->editor($request, $patient, $rx, $prefill);
    }

    public function edit(Request $request, Patient $patient, PatientPrescription $prescription): View|RedirectResponse
    {
        $this->authorize('managePrescriptions', $patient);
        $this->owned($prescription, $patient);
        $this->authorize('modifyRecord', [$patient, $prescription]);
        if (! $prescription->isDraft()) {
            return $this->back($patient, 'prescriptions', __('This prescription is final. Use "Correct" to change it.'));
        }

        return $this->editor($request, $patient, $prescription->load('items'));
    }

    public function store(PrescriptionRequest $request, Patient $patient): RedirectResponse
    {
        $this->authorize('managePrescriptions', $patient);
        $rx = $this->prescriptions->save($patient, null, $request->validated(), $request->wantsFinal());
        $saved = $this->maybeSaveTemplate($request, $rx);

        return $this->done($request, $patient, $rx, ($request->wantsFinal() ? __('Prescription finalized.') : __('Draft saved.')).$saved);
    }

    public function update(PrescriptionRequest $request, Patient $patient, PatientPrescription $prescription): RedirectResponse
    {
        $this->authorize('managePrescriptions', $patient);
        $this->owned($prescription, $patient);
        $rx = $this->prescriptions->save($patient, $prescription, $request->validated(), $request->wantsFinal());
        $saved = $this->maybeSaveTemplate($request, $rx);

        return $this->done($request, $patient, $rx, ($request->wantsFinal() ? __('Prescription finalized.') : __('Draft saved.')).$saved);
    }

    /** Finalize a saved draft from the list. */
    public function finalize(Request $request, Patient $patient, PatientPrescription $prescription): RedirectResponse
    {
        $this->authorize('managePrescriptions', $patient);
        $this->owned($prescription, $patient);
        $this->authorize('modifyRecord', [$patient, $prescription]);
        $this->prescriptions->finalize($prescription);

        return $this->back($patient, 'prescriptions', __('Prescription finalized.'));
    }

    /** Correct a final prescription: a new linked draft (the original stays as it is until the correction is finalized). */
    public function correct(CorrectPrescriptionRequest $request, Patient $patient, PatientPrescription $prescription): RedirectResponse
    {
        $this->owned($prescription, $patient);
        $draft = $this->prescriptions->startCorrection($prescription, $request->validated('reason'));

        return redirect()->route('records.prescriptions.edit', [$patient, $draft])->with('success', __('A correction draft (version :v1) was started. The original stays unchanged until you finalize this one.', ['v1' => $draft->version]));
    }

    /** Only a draft can be discarded. */
    public function destroy(Patient $patient, PatientPrescription $prescription): RedirectResponse
    {
        $this->authorize('managePrescriptions', $patient);
        $this->owned($prescription, $patient);
        $this->authorize('modifyRecord', [$patient, $prescription]);
        $this->prescriptions->discard($prescription);

        return $this->back($patient, 'prescriptions', __('Draft discarded.'));
    }

    /** A clean printable page for the patient (browser print / save as PDF). Opening it is audited. */
    public function print(Patient $patient, PatientPrescription $prescription): View
    {
        $this->authorize('viewRecords', $patient);
        $this->owned($prescription, $patient);
        $this->prescriptions->auditPrint($prescription);

        return view('records.prescription-print', [
            'patient' => $patient, 'rx' => $prescription->load(['items', 'doctor.department', 'supersedes']),
            'replacement' => $prescription->isSuperseded() ? $prescription->replacedBy()->where('status', PatientPrescription::FINAL)->first() : null,
        ]);
    }

    private function editor(Request $request, Patient $patient, PatientPrescription $rx, ?array $prefill = null): View
    {
        $ownDoctorId = $request->user()->doctorProfile?->id;

        return view('records.prescription-form', [
            'patient' => $patient, 'rx' => $rx, 'doctors' => Doctor::active()->orderBy('name')->get(['id', 'name']), 'ownDoctorId' => $request->user()->hasRole('doctor') ? $ownDoctorId : null,
            'visits' => Visit::query()->where('patient_id', $patient->id)->latest('visit_date')->latest('id')->limit(30)->get(['id', 'visit_date', 'chief_complaint']),
            'return' => $this->safeReturn($request, $patient),
            'prefill' => $prefill,
            'myTemplates' => $rx->exists ? collect() : \App\Models\PrescriptionTemplate::query()->visibleTo($request->user())->orderBy('name')->get(['id', 'name', 'shared', 'user_id']),
            'lastIssued' => $rx->exists ? null : $this->templates->lastIssued($patient),
        ]);
    }

    /** After saving: back to the consultation the doctor came from, else the prescriptions tab. Only local paths are followed. */
    private function done(Request $request, Patient $patient, PatientPrescription $rx, string $message): RedirectResponse
    {
        $return = $this->safeReturn($request, $patient);
        if ($return !== null && ! $rx->isDraft()) {
            return redirect()->to($return)->with('success', $message);
        }

        return $rx->isDraft()
            ? redirect()->route('records.prescriptions.edit', array_filter(['patient' => $patient, 'prescription' => $rx, 'return' => $return]))->with('success', $message)
            : $this->back($patient, 'prescriptions', $message);
    }

    /** "Also save as a template" ticked on the form: keep the medicines (never the patient, date or internal notes). @return string a sentence to add to the success message */
    private function maybeSaveTemplate(PrescriptionRequest $request, PatientPrescription $rx): string
    {
        $name = $request->validated('save_template_name');
        if (blank($name)) {
            return '';
        }
        $this->templates->create($rx->load('items'), $request->user(), $name, (bool) $request->validated('save_template_shared'));

        return ' '.__('Saved as the template ":v1".', ['v1' => $name]);
    }

    private function safeReturn(Request $request, Patient $patient): ?string
    {
        $return = (string) $request->input('return', $request->query('return', ''));

        return preg_match('#^/visits/\d+/consultations/[a-z_]+$#', $return) ? $return : null;
    }
}
