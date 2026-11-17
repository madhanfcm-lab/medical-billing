<?php

namespace App\Http\Controllers\Records;

use App\Http\Requests\Records\MedicationRequest;
use App\Models\Patient;
use App\Models\PatientMedication;
use Illuminate\Http\RedirectResponse;

class PatientMedicationController extends RecordsController
{
    public function store(MedicationRequest $request, Patient $patient): RedirectResponse
    {
        $this->authorize('manageRecords', $patient);
        $this->records->saveMedication($patient, null, $request->validated());

        return $this->back($patient, 'medications', 'Medication added.');
    }

    public function update(MedicationRequest $request, Patient $patient, PatientMedication $medication): RedirectResponse
    {
        $this->authorize('manageRecords', $patient);
        $this->owned($medication, $patient);
        $this->records->saveMedication($patient, $medication, $request->validated());

        return $this->back($patient, 'medications', 'Medication updated.');
    }

    public function destroy(Patient $patient, PatientMedication $medication): RedirectResponse
    {
        $this->authorize('manageRecords', $patient);
        $this->owned($medication, $patient);
        $this->records->deleteMedication($medication);

        return $this->back($patient, 'medications', 'Medication removed.');
    }
}
