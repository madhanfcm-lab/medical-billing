<?php

namespace App\Http\Requests\Expenses;

use Illuminate\Foundation\Http\FormRequest;

/** A reason, required when rejecting an expense or reversing an approval. */
class ExpenseNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('expenses.approve');
    }

    public function rules(): array
    {
        return ['note' => ['required', 'string', 'min:3', 'max:255']];
    }

    public function messages(): array
    {
        return ['note.required' => 'Please give a reason.'];
    }
}
