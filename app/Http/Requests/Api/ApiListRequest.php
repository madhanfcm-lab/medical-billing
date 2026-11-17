<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/** Paging and sorting shared by every list endpoint; each subclass adds its own filters and the permission it needs. */
abstract class ApiListRequest extends FormRequest
{
    /** The permission a person needs to list this resource (checked again here, as well as on the route). */
    abstract protected function permission(): string;

    /** @return array<string, mixed> */
    protected function filterRules(): array
    {
        return [];
    }

    public function authorize(): bool
    {
        return $this->user()->can($this->permission());
    }

    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('api.max_per_page')],
            'sort' => ['nullable', 'in:asc,desc'],
        ] + $this->filterRules();
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? config('api.per_page'));
    }

    public function direction(): string
    {
        return $this->validated('sort') ?? 'desc';
    }
}
