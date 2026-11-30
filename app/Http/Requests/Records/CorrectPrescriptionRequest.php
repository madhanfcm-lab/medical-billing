<?php

namespace App\Http\Requests\Records;

/** Starting a correction of a final prescription: the same people who may write it, and a short reason that is kept with the new version. */
class CorrectPrescriptionRequest extends RecordsRequest
{
    public function authorize(): bool
    {
        $rx = $this->route('prescription');

        return $this->user()->can('managePrescriptions', $this->patient()) && $rx !== null && $this->user()->can('modifyRecord', [$this->patient(), $rx]);
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:255']];
    }

    public function messages(): array
    {
        return ['reason.required' => __('Say what is being corrected and why.'), 'reason.min' => __('Please give a short reason (at least 5 characters).')];
    }
}
