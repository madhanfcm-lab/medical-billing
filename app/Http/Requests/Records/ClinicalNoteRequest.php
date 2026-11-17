<?php

namespace App\Http\Requests\Records;

use App\Enums\ClinicalNoteType;
use Illuminate\Validation\Rule;

class ClinicalNoteRequest extends RecordsRequest
{
    public function authorize(): bool
    {
        $note = $this->route('note');

        return $this->user()->can('manageRecords', $this->patient())
            && ($note === null || $this->user()->can('modifyRecord', [$this->patient(), $note]));
    }

    protected function prepareForValidation(): void
    {
        $this->forceOwnDoctor();
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(ClinicalNoteType::class)],
            'title' => ['nullable', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:8000'],
            'noted_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ] + $this->doctorAndVisitRules();
    }

    public function messages(): array
    {
        return ['body.required' => __('Please write the note.'), 'noted_on.before_or_equal' => 'The date cannot be in the future.'];
    }
}
