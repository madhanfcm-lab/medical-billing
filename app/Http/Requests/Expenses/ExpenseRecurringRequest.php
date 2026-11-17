<?php

namespace App\Http\Requests\Expenses;

use App\Enums\ExpenseFrequency;
use App\Enums\PaymentMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseRecurringRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('expenses.manage');
    }

    public function rules(): array
    {
        $current = $this->route('recurring')?->expense_category_id;

        return [
            'title' => ['required', 'string', 'max:150'],
            'expense_category_id' => ['required', 'integer', org_exists('expense_categories')->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $current ?? 0))],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'],
            'payment_method' => ['required', Rule::enum(PaymentMode::class)],
            'payee' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'frequency' => ['required', Rule::enum(ExpenseFrequency::class)],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.today()->addYear()->toDateString()],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => __('Give the schedule a name, e.g. "Clinic rent".'),
            'expense_category_id.exists' => __('Select an active category of this clinic.'),
            'end_date.after_or_equal' => __('The end date cannot be before the start date.'),
        ];
    }
}
