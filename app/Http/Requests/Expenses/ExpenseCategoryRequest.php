<?php

namespace App\Http\Requests\Expenses;

use App\Models\ExpenseCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ExpenseCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('expenses.manage');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', 'regex:/[\pL\pN]/u'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [function ($v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $own = $this->route('category')?->id;
            $slug = Str::slug((string) $this->input('name'));
            if ($slug === '' || ExpenseCategory::query()->where('slug', $slug)->when($own, fn ($q) => $q->whereKeyNot($own))->exists()) {
                $v->errors()->add('name', __('A category with this name already exists.'));
            }
        }];
    }
}
