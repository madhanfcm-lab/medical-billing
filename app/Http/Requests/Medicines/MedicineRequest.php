<?php

namespace App\Http\Requests\Medicines;

use App\Models\Medicine;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Adding or editing a catalogue medicine. The same medicine (name + strength + form) cannot be entered twice. */
class MedicineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('prescriptions.manage');
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'generic_name', 'brand_name', 'strength', 'manufacturer'] as $k) {
            if (is_string($this->input($k))) {
                $this->merge([$k => trim((string) preg_replace('/\s+/u', ' ', $this->input($k)))]);
            }
        }
        $this->merge(['is_active' => $this->boolean('is_active', true)]);
        // Blank pharmacy fields mean "unchanged default": one stock unit = one prescribing unit, no GST.
        foreach (['pack_size' => '1', 'gst_percent' => '0'] as $k => $default) {
            if ($this->has($k) && trim((string) $this->input($k)) === '') {
                $this->merge([$k => $default]);
            }
        }
    }

    public function rules(): array
    {
        $keys = fn (string $k) => Rule::in(array_keys((array) config('prescribing.'.$k)));
        $self = $this->route('medicine');

        return [
            'name' => ['required', 'string', 'max:150'],
            'generic_name' => ['nullable', 'string', 'max:150'],
            'brand_name' => ['nullable', 'string', 'max:150'],
            'strength' => ['nullable', 'string', 'max:60'],
            'dosage_form' => ['nullable', $keys('dosage_forms')],
            'route' => ['nullable', $keys('routes')],
            'manufacturer' => ['nullable', 'string', 'max:150'],
            'unit' => ['nullable', $keys('units')],
            'is_active' => ['boolean'],
            // Pharmacy pricing and packing: for people who may see stock, like the stock link below.
            'pack_size' => [Rule::prohibitedIf(! $this->user()->can('inventory.view')), 'nullable', 'numeric', 'min:0.001', 'max:100000', 'decimal:0,3'],
            'selling_price' => [Rule::prohibitedIf(! $this->user()->can('inventory.view')), 'nullable', 'numeric', 'min:0', 'max:10000000', 'decimal:0,2'],
            'gst_percent' => [Rule::prohibitedIf(! $this->user()->can('inventory.view')), 'nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'hsn_code' => [Rule::prohibitedIf(! $this->user()->can('inventory.view')), 'nullable', 'string', 'max:20'],
            // Linking to a stock item is for people who may see stock; one stock item belongs to at most one medicine.
            'inventory_item_id' => [Rule::prohibitedIf(! $this->user()->can('inventory.view')), 'nullable', 'integer', org_exists('inventory_items'),
                Rule::unique('medicines', 'inventory_item_id')->where(fn ($q) => $q->where('organization_id', app(\App\Support\CurrentBranch::class)->organizationWriteId()))->ignore($self?->id)],
        ];
    }

    public function after(): array
    {
        return [function ($v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $key = Medicine::dedupeKey($this->input('name'), $this->input('strength'), $this->input('dosage_form'));
            $twin = Medicine::query()->where('dedupe_key', $key)->when($this->route('medicine'), fn ($q, $m) => $q->whereKeyNot($m->id))->first();
            if ($twin) {
                $v->errors()->add('name', __(':v1 is already in the catalogue (same name, strength and form).', ['v1' => $twin->displayName()]).($twin->is_active ? '' : ' '.__('It is switched off: turn it back on instead.')));
            }
        }];
    }

    public function messages(): array
    {
        return ['inventory_item_id.unique' => __('That stock item is already linked to another medicine.')];
    }
}
