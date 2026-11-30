<?php

namespace App\Http\Requests\Investigations;

use App\Enums\InvestigationCategory;
use App\Models\Investigation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Adding or editing a catalogue test. The same name in the same type cannot be entered twice. */
class InvestigationCatalogueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('investigations.manage');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim((string) preg_replace('/\s+/u', ' ', $this->input('name')))]);
        }
        $this->merge(['is_active' => $this->boolean('is_active', true)]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::enum(InvestigationCategory::class)],
            'service_id' => ['nullable', 'integer', org_exists('services')->where('is_active', true)->whereNull('deleted_at')],
            'preparation' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [function ($v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $key = Investigation::dedupeKey($this->input('name'), $this->input('category'));
            $twin = Investigation::query()->where('dedupe_key', $key)->when($this->route('investigation'), fn ($q, $i) => $q->whereKeyNot($i->id))->first();
            if ($twin) {
                $v->errors()->add('name', __(':v1 is already in the catalogue.', ['v1' => $twin->name]).($twin->is_active ? '' : ' '.__('It is switched off: turn it back on instead.')));
            }
        }];
    }
}
