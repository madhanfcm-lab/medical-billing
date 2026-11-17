<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransferRequest extends FormRequest
{
    use InventoryLineRules;

    public function authorize(): bool
    {
        return $this->user()->can('inventory.manage');
    }

    protected function prepareForValidation(): void
    {
        $this->dropEmptyLines();
    }

    public function rules(): array
    {
        // both branches must be ones this person may work in (and so, of this clinic)
        $mine = $this->user()->accessibleBranches()->pluck('id')->all();

        return [
            'from_branch_id' => ['required', 'integer', Rule::in($mine)],
            'to_branch_id' => ['required', 'integer', Rule::in($mine), 'different:from_branch_id'],
            'transfer_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
        ] + $this->lineRules();
    }

    public function messages(): array
    {
        return [
            'from_branch_id.in' => __('You cannot send stock from that branch.'), 'to_branch_id.in' => __('You cannot send stock to that branch.'),
            'to_branch_id.different' => __('Choose a different branch to send the stock to.'),
            'transfer_date.before_or_equal' => __('The date cannot be in the future.'),
        ] + $this->lineMessages();
    }
}
