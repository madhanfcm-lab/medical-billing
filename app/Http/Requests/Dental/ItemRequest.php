<?php

namespace App\Http\Requests\Dental;

/** Add a procedure to a plan, or edit one. */
class ItemRequest extends DentalRequest
{
    protected function prepareForValidation(): void
    {
        $this->blankToNull(['planned_date', 'doctor_id']);
        $this->merge([
            'discount_amount' => $this->input('discount_amount') === null || $this->input('discount_amount') === '' ? 0 : $this->input('discount_amount'),
            'teeth' => array_values(array_filter((array) $this->input('teeth', []), fn ($t) => $t !== '' && $t !== null)),
        ]);
    }

    public function rules(): array
    {
        return $this->itemRules();
    }

    public function messages(): array
    {
        return parent::messages() + [
            'service_id.required' => __('Choose a service (it carries the price and tax used for billing).'),
            'estimated_price.required' => __('Enter the price.'),
            'estimated_price.decimal' => __('A price can have at most 2 decimal places.'),
        ];
    }
}
