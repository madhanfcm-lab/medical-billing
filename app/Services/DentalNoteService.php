<?php

namespace App\Services;

use App\Models\DentalNote;
use App\Models\Patient;
use Illuminate\Support\Facades\Auth;

class DentalNoteService
{
    /** @param  array<string, mixed>  $data */
    public function add(Patient $patient, array $data): DentalNote
    {
        $note = new DentalNote([
            'patient_id' => $patient->id,
            'dental_plan_id' => $data['dental_plan_id'] ?? null,
            'dental_plan_item_id' => $data['dental_plan_item_id'] ?? null,
            'visit_id' => $data['visit_id'] ?? null,
            'doctor_id' => $data['doctor_id'] ?? Auth::user()?->doctorProfile?->id,
            'type' => $data['type'],
            'tooth' => $data['tooth'] ?? null,
            'body' => $data['body'],
            'noted_on' => $data['noted_on'] ?? today()->toDateString(),
        ]);
        $note->organization_id = $patient->organization_id;
        $note->branch_id = $patient->branch_id;
        $note->save();

        return $note;
    }
}
