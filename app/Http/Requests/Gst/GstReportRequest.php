<?php

namespace App\Http\Requests\Gst;

use App\Http\Requests\ReportRequest;

/** Filters of the GST screen and its exports. Reuses the report branch picker (a branch the user cannot work in is a 403). */
class GstReportRequest extends ReportRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('gst.view');
    }

    public function rules(): array
    {
        return [
            'fy' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'doctor_id' => ['nullable', 'integer', org_exists('doctors')],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + ['fy.between' => __('Choose a valid financial year.'), 'month.between' => 'Choose a valid month.'];
    }
}
