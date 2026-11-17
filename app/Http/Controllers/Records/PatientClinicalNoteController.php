<?php

namespace App\Http\Controllers\Records;

use App\Http\Requests\Records\ClinicalNoteRequest;
use App\Models\Patient;
use App\Models\PatientClinicalNote;
use Illuminate\Http\RedirectResponse;

class PatientClinicalNoteController extends RecordsController
{
    public function store(ClinicalNoteRequest $request, Patient $patient): RedirectResponse
    {
        $this->authorize('manageRecords', $patient);
        $this->records->saveNote($patient, null, $request->validated());

        return $this->back($patient, 'notes', 'Note saved.');
    }

    public function update(ClinicalNoteRequest $request, Patient $patient, PatientClinicalNote $note): RedirectResponse
    {
        $this->authorize('manageRecords', $patient);
        $this->owned($note, $patient);
        $this->records->saveNote($patient, $note, $request->validated());

        return $this->back($patient, 'notes', 'Note updated.');
    }

    public function destroy(Patient $patient, PatientClinicalNote $note): RedirectResponse
    {
        $this->authorize('manageRecords', $patient);
        $this->owned($note, $patient);
        $this->authorize('modifyRecord', [$patient, $note]);
        $this->records->deleteNote($note);

        return $this->back($patient, 'notes', 'Note removed.');
    }
}
