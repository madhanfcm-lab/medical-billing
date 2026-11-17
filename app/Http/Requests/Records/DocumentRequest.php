<?php

namespace App\Http\Requests\Records;

use App\Enums\DocumentCategory;
use Illuminate\Validation\Rule;

class DocumentRequest extends RecordsRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewDocuments', $this->patient());
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.config('records.max_upload_kb'), 'mimes:pdf,jpg,jpeg,png,webp'],
            'category' => ['required', Rule::enum(DocumentCategory::class)],
            'title' => ['required', 'string', 'max:150'],
            'document_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'visit_id' => ['nullable', 'integer', branch_exists('visits')->where('patient_id', $this->patient()->id)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => __('Please choose a file.'),
            'file.max' => 'The file is too large (limit '.round(config('records.max_upload_kb') / 1024).' MB).',
            'file.mimes' => __('Only PDF, JPG, PNG or WebP files can be attached.'),
            'title.required' => __('Please give the document a title.'),
        ];
    }
}
