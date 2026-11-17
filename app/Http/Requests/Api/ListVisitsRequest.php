<?php

namespace App\Http\Requests\Api;

class ListVisitsRequest extends ApiListRequest
{
    protected function permission(): string
    {
        return 'visits.view';
    }

    protected function filterRules(): array
    {
        return [
            'patient_id' => ['nullable', 'integer'],
            'doctor_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
