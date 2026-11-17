<?php

namespace App\Http\Requests\Api;

use App\Enums\Gender;
use Illuminate\Validation\Rule;

class ListPatientsRequest extends ApiListRequest
{
    protected function permission(): string
    {
        return 'patients.view';
    }

    protected function filterRules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],   // name, phone or UHID contains
            'gender' => ['nullable', Rule::enum(Gender::class)],
        ];
    }
}
