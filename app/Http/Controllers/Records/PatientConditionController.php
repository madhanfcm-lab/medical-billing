<?php

namespace App\Http\Controllers\Records;

use App\Http\Requests\Records\ConditionRequest;
use App\Models\Patient;
use App\Models\PatientCondition;
use Illuminate\Http\RedirectResponse;

class PatientConditionController extends RecordsController
{
    public function store(ConditionRequest $request, Patient $patient): RedirectResponse
    {
        $this->authorize('manageRecords', $patient);
        $this->records->saveCondition($patient, null, $request->validated());

        return $this->back($patient, 'conditions', 'Condition added.');
    }

    public function update(ConditionRequest $request, Patient $patient, PatientCondition $condition): RedirectResponse
    {
        $this->authorize('manageRecords', $patient);
        $this->owned($condition, $patient);
        $this->records->saveCondition($patient, $condition, $request->validated());

        return $this->back($patient, 'conditions', 'Condition updated.');
    }

    public function destroy(Patient $patient, PatientCondition $condition): RedirectResponse
    {
        $this->authorize('manageRecords', $patient);
        $this->owned($condition, $patient);
        $this->records->deleteCondition($condition);

        return $this->back($patient, 'conditions', 'Condition removed.');
    }
}
