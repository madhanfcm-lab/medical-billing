<?php

namespace App\Http\Requests\Doctors;

use App\Models\DoctorSchedule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A doctor's usual week at one branch. */
class UpdateDoctorScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('schedules.manage');
    }

    public function rules(): array
    {
        $rules = ['branch_id' => ['required', 'integer', org_exists('branches')]];

        foreach (array_keys(DoctorSchedule::WEEKDAYS) as $d) {
            $rules["days.$d.enabled"] = ['nullable', 'boolean'];
            $rules["days.$d.start"] = ["required_if:days.$d.enabled,1", 'nullable', 'date_format:H:i'];
            $rules["days.$d.end"] = ["required_if:days.$d.enabled,1", 'nullable', 'date_format:H:i'];
            $rules["days.$d.break_start"] = ['nullable', 'date_format:H:i'];
            $rules["days.$d.break_end"] = ['nullable', 'date_format:H:i'];
            $rules["days.$d.slot"] = ['nullable', 'integer', Rule::in(DoctorSchedule::SLOT_MINUTES)];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            foreach (DoctorSchedule::WEEKDAYS as $n => $name) {
                $d = $this->input("days.$n", []);
                if (empty($d['enabled'])) {
                    continue;
                }
                if ($d['end'] <= $d['start']) {
                    $v->errors()->add("days.$n.end", "$name: closing time must be after the opening time.");

                    continue;
                }
                $bs = $d['break_start'] ?? null;
                $be = $d['break_end'] ?? null;
                if (($bs === null) !== ($be === null)) {
                    $v->errors()->add("days.$n.break_end", "$name: give both the start and the end of the break, or neither.");
                } elseif ($bs !== null && ($be <= $bs || $bs < $d['start'] || $be > $d['end'])) {
                    $v->errors()->add("days.$n.break_end", "$name: the break must be inside working hours and end after it starts.");
                }
            }
        }];
    }

    /** @return array<int, array{enabled: bool, start: ?string, end: ?string, break_start: ?string, break_end: ?string, slot: int}> */
    public function week(): array
    {
        $out = [];
        foreach (array_keys(DoctorSchedule::WEEKDAYS) as $n) {
            $d = $this->input("days.$n", []);
            $out[$n] = [
                'enabled' => ! empty($d['enabled']), 'start' => $d['start'] ?? null, 'end' => $d['end'] ?? null,
                'break_start' => $d['break_start'] ?? null, 'break_end' => $d['break_end'] ?? null, 'slot' => (int) ($d['slot'] ?? 15),
            ];
        }

        return $out;
    }
}
