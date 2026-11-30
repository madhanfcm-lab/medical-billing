<?php

namespace App\Http\Requests\Investigations;

use App\Http\Requests\Records\RecordsRequest;

class RecordResultRequest extends RecordsRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('resultInvestigations', $this->patient());
    }

    public function rules(): array
    {
        return [
            'result_summary' => ['nullable', 'string', 'max:5000'],
            'result_flag' => ['nullable', 'in:normal,abnormal,critical'],
            'resulted_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'file' => ['nullable', 'file', 'max:'.config('records.max_upload_kb'), 'mimes:pdf,jpg,jpeg,png,webp'],
        ];
    }

    public function messages(): array
    {
        return ['file.max' => 'The file is too large (limit '.round(config('records.max_upload_kb') / 1024).' MB).', 'file.mimes' => __('Only PDF, JPG, PNG or WebP files can be attached.')];
    }
}
