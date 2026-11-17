<?php

namespace App\Http\Requests\Api;

use App\Enums\DentalStatus;
use Illuminate\Validation\Rule;

class ListDentalPlansRequest extends ApiListRequest
{
    protected function permission(): string
    {
        return 'dental.view';
    }

    protected function filterRules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(DentalStatus::class)],
            'patient_id' => ['nullable', 'integer'],
            'doctor_id' => ['nullable', 'integer'],
        ];
    }
}
