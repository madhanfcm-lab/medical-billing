<?php

namespace App\Http\Requests\Dental;

class VoidFindingRequest extends DentalRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:255']];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Say why this entry is being voided.'];
    }
}
