<?php

namespace App\Http\Requests\Records;

use App\Models\Patient;
use Illuminate\Foundation\Http\FormRequest;

/** Base of the medical-record forms: they all live under patients/{patient}/records. */
abstract class RecordsRequest extends FormRequest
{
    protected function patient(): Patient
    {
        return $this->route('patient');
    }

    /** A doctor can only write under their own profile; everyone else may name the doctor. */
    protected function forceOwnDoctor(): void
    {
        if ($this->user()->hasRole('doctor')) {
            $this->merge(['doctor_id' => $this->user()->doctorProfile?->id]);
        }
    }

    /** @return array<string, mixed> the doctor and visit rules shared by notes and prescriptions */
    protected function doctorAndVisitRules(): array
    {
        return [
            'doctor_id' => ['nullable', 'integer', org_exists('doctors')->where('is_active', true)->whereNull('deleted_at')],
            'visit_id' => ['nullable', 'integer', branch_exists('visits')->where('patient_id', $this->patient()->id)],
        ];
    }
}
