<?php

namespace App\Http\Requests\Doctors;

use App\Models\DoctorTimeOff;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Leave or a blocked stretch of time. Leave the times empty for whole days. */
class StoreDoctorTimeOffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('schedules.manage');
    }

    public function rules(): array
    {
        return [
            'from_date' => ['required', 'date_format:Y-m-d'],
            'from_time' => ['nullable', 'date_format:H:i'],
            'to_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'to_time' => ['nullable', 'date_format:H:i'],
            'kind' => ['required', Rule::in(array_keys(DoctorTimeOff::KINDS))],
            'branch_id' => ['nullable', 'integer', org_exists('branches')],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isEmpty() && $this->startsAt()->gte($this->endsAt())) {
                $v->errors()->add('to_date', __('The end must be after the start.'));
            }
        }];
    }

    public function messages(): array
    {
        return ['to_date.after_or_equal' => 'The last day can not be before the first day.'];
    }

    public function startsAt(): Carbon
    {
        return Carbon::parse($this->input('from_date').' '.($this->input('from_time') ?: '00:00'));
    }

    /** With no end time the whole last day is covered, so it ends at the start of the next day. */
    public function endsAt(): Carbon
    {
        return $this->filled('to_time')
            ? Carbon::parse($this->input('to_date').' '.$this->input('to_time'))
            : Carbon::parse($this->input('to_date'))->addDay()->startOfDay();
    }

    /** @return array<string, mixed> */
    public function timeOff(): array
    {
        return [
            'starts_at' => $this->startsAt(), 'ends_at' => $this->endsAt(), 'kind' => $this->validated('kind'),
            'branch_id' => $this->validated('branch_id'), 'reason' => $this->validated('reason'),
        ];
    }
}
