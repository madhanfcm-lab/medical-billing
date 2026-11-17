<?php

namespace App\Http\Requests\Payroll;

use App\Enums\PayrollCalcType;
use App\Enums\PayrollComponentKind;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveStructureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('payroll.manage');
    }

    protected function prepareForValidation(): void
    {
        // blank rows (the form always keeps one empty line) are not components
        $lines = collect($this->input('lines', []))->filter(fn ($l) => is_array($l) && collect($l)->only(['name', 'value'])->filter(fn ($v) => filled($v))->isNotEmpty())->values()->all();
        $this->merge(['lines' => $lines]);
    }

    public function rules(): array
    {
        return [
            'effective_from' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.today()->addYear()->toDateString()],
            'basic_salary' => ['required', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['array', 'max:20'],
            'lines.*.name' => ['required', 'string', 'max:100'],
            'lines.*.kind' => ['required', Rule::enum(PayrollComponentKind::class)],
            'lines.*.calc_type' => ['required', Rule::enum(PayrollCalcType::class)],
            'lines.*.value' => ['required', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'lines.*.prorate' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            foreach ((array) $this->input('lines', []) as $i => $line) {
                if ($line['calc_type'] === PayrollCalcType::PercentOfBasic->value && (float) $line['value'] > 100) {
                    $v->errors()->add("lines.$i.value", 'A percentage cannot be more than 100.');
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'effective_from.required' => __('Enter the date this pay starts from.'),
            'basic_salary.required' => __('Enter the monthly basic salary.'),
            'basic_salary.decimal' => __('Amount can have at most 2 decimal places.'),
            'lines.*.name.required' => __('Give every component a name.'),
            'lines.*.value.required' => __('Enter an amount or percentage for every component.'),
            'lines.*.value.decimal' => __('Use at most 2 decimal places.'),
        ];
    }
}
