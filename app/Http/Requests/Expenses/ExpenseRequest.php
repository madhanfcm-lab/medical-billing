<?php

namespace App\Http\Requests\Expenses;

use App\Enums\PaymentMode;
use App\Models\Expense;
use App\Services\ExpenseService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $expense = $this->route('expense');

        return $expense instanceof Expense ? $this->user()->can('update', $expense) : $this->user()->can('create', Expense::class);
    }

    public function rules(): array
    {
        $current = $this->route('expense')?->expense_category_id;

        return [
            // the category must belong to this clinic and be active (an existing entry may keep its now-inactive category)
            'expense_category_id' => ['required', 'integer', org_exists('expense_categories')->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $current ?? 0))],
            'expense_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:2000-01-01'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'],
            'payment_method' => ['required', Rule::enum(PaymentMode::class)],
            'payee' => ['nullable', 'string', 'max:150'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'receipt' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp', 'max:5120'],
            'remove_receipt' => ['nullable', 'boolean'],
            'action' => ['nullable', Rule::in([ExpenseService::ACTION_DRAFT, ExpenseService::ACTION_SUBMIT, ExpenseService::ACTION_APPROVE])],
        ];
    }

    /** Only the fields stored on the expense (not the file or the button). */
    public function expenseData(): array
    {
        return $this->safe()->only(['expense_category_id', 'expense_date', 'amount', 'payment_method', 'payee', 'reference_no', 'description']);
    }

    public function after(): array
    {
        return [function ($v) {
            if ($this->input('action') === ExpenseService::ACTION_APPROVE && ! $this->user()->can('approveOwn', Expense::class)) {
                $v->errors()->add('action', 'You cannot approve your own entry. Submit it for approval instead.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'expense_category_id.required' => 'Select a category.',
            'expense_category_id.exists' => 'Select an active category of this clinic.',
            'expense_date.required' => 'Enter the expense date.',
            'expense_date.before_or_equal' => 'The expense date cannot be in the future.',
            'amount.required' => 'Enter the amount.',
            'amount.min' => 'Amount must be at least ₹0.01.',
            'amount.decimal' => 'Amount can have at most 2 decimal places.',
            'payment_method.required' => 'Select how it was paid.',
            'receipt.mimes' => 'The receipt must be a PDF, JPG, PNG or WebP file.',
            'receipt.mimetypes' => 'The receipt must be a PDF, JPG, PNG or WebP file.',
            'receipt.max' => 'The receipt can be at most 5 MB.',
        ];
    }
}
