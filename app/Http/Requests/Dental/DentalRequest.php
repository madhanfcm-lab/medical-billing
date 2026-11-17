<?php

namespace App\Http\Requests\Dental;

use App\Models\DentalPlan;
use App\Models\Patient;
use App\Support\DentalNotation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Shared bits of the dental form requests: the patient in the URL, the permission ability, and the common rules. */
abstract class DentalRequest extends FormRequest
{
    /** The DentalPlanPolicy ability needed: open | manage | bill | files */
    protected string $ability = 'manage';

    public function authorize(): bool
    {
        return $this->user()->can($this->ability, [DentalPlan::class, $this->patient()]);
    }

    protected function patient(): Patient
    {
        return $this->route('patient');
    }

    /** A tooth in FDI notation. */
    protected function toothRule(bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'string', Rule::in(DentalNotation::all())];
    }

    protected function doctorRule(): array
    {
        return ['nullable', 'integer', org_exists('doctors')->whereNull('deleted_at')];
    }

    /** A visit of this patient (in the branch being worked in). */
    protected function visitRule(): array
    {
        return ['nullable', 'integer', branch_exists('visits')->where('patient_id', $this->patient()->id)];
    }

    /** A plan of this patient. */
    protected function planRule(): array
    {
        return ['nullable', 'integer', branch_exists('dental_plans')->where('patient_id', $this->patient()->id)];
    }

    /** A procedure of this patient. */
    protected function itemRule(): array
    {
        return ['nullable', 'integer', branch_exists('dental_plan_items')->where('patient_id', $this->patient()->id)];
    }

    /**
     * Rules for one procedure, under $prefix ('' for a single one, 'items.*.' inside a plan).
     *
     * @return array<string, mixed>
     */
    protected function itemRules(string $prefix = ''): array
    {
        return [
            $prefix.'service_id' => ['required', 'integer', org_exists('services')->where('is_active', true)->whereNull('deleted_at')],
            $prefix.'description' => ['nullable', 'string', 'max:255'],
            $prefix.'teeth' => ['nullable', 'array', 'max:32'],
            $prefix.'teeth.*' => ['string', Rule::in(DentalNotation::all())],
            $prefix.'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])],
            $prefix.'estimated_price' => ['required', 'numeric', 'min:0', 'max:9999999.99', 'decimal:0,2'],
            $prefix.'discount_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999.99', 'decimal:0,2'],
            $prefix.'planned_date' => ['nullable', 'date_format:Y-m-d'],
            $prefix.'doctor_id' => $this->doctorRule(),
            $prefix.'status' => ['nullable', Rule::in(['pending', 'planned'])],
        ];
    }

    protected function blankToNull(array $keys): void
    {
        $this->merge(collect($keys)->mapWithKeys(fn ($k) => [$k => $this->input($k) === '' ? null : $this->input($k)])->all());
    }

    public function messages(): array
    {
        return [
            'tooth.in' => __('Choose a valid tooth (FDI two-digit number).'),
            'teeth.*.in' => __('One of the teeth is not a valid FDI number.'),
            'items.*.service_id.required' => __('Choose a service for every procedure.'),
            'items.*.estimated_price.required' => __('Enter a price for every procedure.'),
            'items.*.estimated_price.decimal' => __('A price can have at most 2 decimal places.'),
            'items.*.discount_amount.decimal' => __('A discount can have at most 2 decimal places.'),
            'recorded_on.before_or_equal' => __('The date cannot be in the future.'),
            'file.mimes' => __('Upload a JPG, PNG, WebP or PDF.'),
            'file.max' => __('The file is too large (10 MB at most).'),
        ];
    }
}
