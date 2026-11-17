<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;

class GenerateRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('payroll.manage');
    }

    /** <input type="month"> posts 2026-10; it is stored as the 1st of the month. */
    protected function prepareForValidation(): void
    {
        $month = (string) $this->input('month');
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $this->merge(['month' => $month.'-01']);
        }
    }

    public function rules(): array
    {
        return [
            'month' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.today()->endOfMonth()->toDateString()],
        ];
    }

    public function messages(): array
    {
        return [
            'month.required' => __('Choose the salary month.'),
            'month.date_format' => __('Choose a valid month.'),
            'month.before_or_equal' => __('Payroll cannot be generated for a future month.'),
        ];
    }
}
