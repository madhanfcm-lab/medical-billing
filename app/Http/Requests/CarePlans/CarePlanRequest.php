<?php

namespace App\Http\Requests\CarePlans;

use App\Enums\Specialty;
use App\Http\Requests\Records\RecordsRequest;
use Illuminate\Validation\Rule;

/** Writing or changing a care plan. Prices are taken from the service list unless a price is typed; the service enforces the rest. */
class CarePlanRequest extends RecordsRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageCarePlans', $this->patient());
    }

    protected function prepareForValidation(): void
    {
        $this->forceOwnDoctor();
    }

    public function rules(): array
    {
        return $this->doctorAndVisitRules() + [
            'title' => ['required', 'string', 'max:150'],
            'specialty' => ['nullable', Rule::enum(Specialty::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*' => ['array'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.service_id' => ['nullable', 'integer'],
            'items.*.description' => ['nullable', 'string', 'max:200'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['title.required' => __('Give the plan a short title, for example "Cataract surgery, right eye".'), 'items.required' => __('Add at least one procedure to the plan.')];
    }
}
