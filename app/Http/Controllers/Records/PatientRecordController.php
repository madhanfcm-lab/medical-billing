<?php

namespace App\Http\Controllers\Records;

use App\Http\Requests\Records\ProfileRequest;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientClinicalNote;
use App\Models\PatientCondition;
use App\Models\PatientDocument;
use App\Models\PatientMedicalProfile;
use App\Models\PatientMedication;
use App\Models\PatientPrescription;
use App\Services\PatientTimeline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class PatientRecordController extends RecordsController
{
    private const TABS = ['summary', 'conditions', 'medications', 'notes', 'prescriptions', 'documents', 'trends', 'timeline'];

    public function index(Request $request, Patient $patient, PatientTimeline $timeline): View
    {
        $user = $request->user();
        $canRecords = $user->can('viewRecords', $patient);
        $canDocuments = $user->can('viewDocuments', $patient);
        abort_unless($canRecords || $canDocuments, 403);

        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : ($canRecords ? 'summary' : 'documents');
        $patientId = $patient->id;

        $data = [
            'patient' => $patient, 'tab' => $tab, 'canRecords' => $canRecords, 'canDocuments' => $canDocuments,
            'canManage' => $user->can('manageRecords', $patient), 'canPrescribe' => $user->can('managePrescriptions', $patient),
            'isAdmin' => $user->hasRole('admin'),
            'ownDoctorId' => $user->hasRole('doctor') ? $user->doctorProfile?->id : null,
            'doctors' => Doctor::active()->orderBy('name')->get(['id', 'name']),
            'visits' => $patient->visits()->with('doctor:id,name')->latest('visit_date')->latest('id')->limit(50)->get(['id', 'patient_id', 'doctor_id', 'visit_date', 'chief_complaint']),
            'profile' => null, 'conditions' => collect(), 'medications' => collect(), 'notes' => collect(), 'prescriptions' => collect(), 'documents' => collect(), 'visitNotes' => collect(),
            'timeline' => collect(), 'trends' => [],
        ];

        if ($canRecords) {
            $data['profile'] = PatientMedicalProfile::query()->where('patient_id', $patientId)->first();
            $data['conditions'] = PatientCondition::query()->where('patient_id', $patientId)->orderByRaw("case status when 'chronic' then 0 when 'active' then 1 else 2 end")->orderBy('name')->get();
            $data['medications'] = PatientMedication::query()->where('patient_id', $patientId)->orderByDesc('is_current')->orderBy('name')->get();
            $data['notes'] = PatientClinicalNote::query()->where('patient_id', $patientId)->with(['doctor:id,name', 'visit:id,visit_date', 'creator:id,name'])->latest('noted_on')->latest('id')->limit(100)->get();
            $data['prescriptions'] = PatientPrescription::query()->where('patient_id', $patientId)->with(['items', 'doctor:id,name', 'visit:id,visit_date'])->latest('prescribed_on')->latest('id')->limit(50)->get();
            $data['visitNotes'] = $user->can('visits.view')
                ? $patient->visits()->with('doctor:id,name')->where(fn ($q) => $q->whereNotNull('diagnosis')->orWhereNotNull('treatment_given')->orWhereNotNull('notes'))
                    ->latest('visit_date')->latest('id')->limit(30)->get()->filter(fn ($v) => $user->can('view', $v))->values()
                : collect();
            $data['timeline'] = $this->timeline($timeline, $patient, $user->can('invoices.view'));
            $data['trends'] = app(\App\Services\MeasurementHistory::class)->for($patient);
        }
        if ($canDocuments) {
            $data['documents'] = PatientDocument::query()->where('patient_id', $patientId)->with(['creator:id,name', 'visit:id,visit_date'])->latest('id')->limit(100)->get();
        }

        return view('records.index', $data);
    }

    public function updateProfile(ProfileRequest $request, Patient $patient): RedirectResponse
    {
        $this->authorize('manageRecords', $patient);
        $this->records->saveProfile($patient, $request->validated());

        return $this->back($patient, 'summary', 'Medical history saved.');
    }

    /** The patient's story without money events for people who may not see billing. */
    private function timeline(PatientTimeline $timeline, Patient $patient, bool $money): Collection
    {
        return $timeline->for($patient)->when(! $money, fn ($c) => $c->reject(fn ($e) => in_array($e['type'], ['bill', 'payment', 'emi'], true)))->values();
    }
}
