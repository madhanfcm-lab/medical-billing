<?php

namespace App\Http\Requests\Investigations;

use App\Enums\InvestigationCategory;
use App\Http\Requests\Records\RecordsRequest;
use Illuminate\Validation\Rule;

/** A doctor's request for tests: catalogue tests (checked) and/or free-text tests. Prices and the catalogue are looked up by the service, never trusted from the form. */
class RequestInvestigationsRequest extends RecordsRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('requestInvestigations', $this->patient());
    }

    protected function prepareForValidation(): void
    {
        $this->forceOwnDoctor();
    }

    public function rules(): array
    {
        return $this->doctorAndVisitRules() + [
            'requested_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'clinical_notes' => ['nullable', 'string', 'max:2000'],
            'catalogue' => ['nullable', 'array', 'max:40'],
            'catalogue.*' => ['integer', org_exists('investigations')->where('is_active', true)],
            'custom' => ['nullable', 'array', 'max:10'],
            'custom.*.name' => ['nullable', 'string', 'max:150'],
            'custom.*.category' => ['nullable', Rule::enum(InvestigationCategory::class)],
        ];
    }

    /** @return list<array<string, mixed>> the tests, in the shape the service takes */
    public function tests(): array
    {
        $tests = collect((array) $this->input('catalogue', []))->unique()->map(fn ($id) => ['investigation_id' => (int) $id])->all();
        foreach ((array) $this->input('custom', []) as $row) {
            if (filled($row['name'] ?? null)) {
                $tests[] = ['name' => $row['name'], 'category' => $row['category'] ?? null];
            }
        }

        return $tests;
    }

    public function messages(): array
    {
        return ['requested_on.before_or_equal' => __('The request date cannot be in the future.')];
    }
}
