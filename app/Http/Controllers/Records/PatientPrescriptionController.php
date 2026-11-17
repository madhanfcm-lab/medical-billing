<?php

namespace App\Http\Controllers\Records;

use App\Http\Requests\Records\PrescriptionRequest;
use App\Models\Patient;
use App\Models\PatientPrescription;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PatientPrescriptionController extends RecordsController
{
    public function store(PrescriptionRequest $request, Patient $patient): RedirectResponse
    {
        $this->authorize('managePrescriptions', $patient);
        $this->records->savePrescription($patient, null, $request->validated());

        return $this->back($patient, 'prescriptions', 'Prescription saved.');
    }

    public function update(PrescriptionRequest $request, Patient $patient, PatientPrescription $prescription): RedirectResponse
    {
        $this->authorize('managePrescriptions', $patient);
        $this->owned($prescription, $patient);
        $this->records->savePrescription($patient, $prescription, $request->validated());

        return $this->back($patient, 'prescriptions', 'Prescription updated.');
    }

    public function destroy(Patient $patient, PatientPrescription $prescription): RedirectResponse
    {
        $this->authorize('managePrescriptions', $patient);
        $this->owned($prescription, $patient);
        $this->authorize('modifyRecord', [$patient, $prescription]);
        $this->records->deletePrescription($prescription);

        return $this->back($patient, 'prescriptions', 'Prescription removed.');
    }

    /** A clean printable page for the patient (browser print / save as PDF). */
    public function print(Patient $patient, PatientPrescription $prescription): View
    {
        $this->authorize('viewRecords', $patient);
        $this->owned($prescription, $patient);

        return view('records.prescription-print', ['patient' => $patient, 'rx' => $prescription->load(['items', 'doctor.department'])]);
    }
}
