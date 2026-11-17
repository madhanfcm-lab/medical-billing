<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\DoctorTimeOff;
use Illuminate\Support\Facades\DB;

/** Saving a doctor's weekly hours and leave. */
class DoctorScheduleService
{
    /**
     * Replace the doctor's week at one branch. Days that are switched off simply have no row. Saving does NOT touch existing
     * appointments; the count of future ones that now fall outside the new hours is returned so the screen can say so.
     *
     * @param  array<int, array{enabled: bool, start: ?string, end: ?string, break_start: ?string, break_end: ?string, slot: int}>  $week  keyed by ISO weekday
     * @return int future open appointments (at that branch) that no longer fit
     */
    public function saveWeek(Doctor $doctor, int $branchId, array $week): int
    {
        DB::transaction(function () use ($doctor, $branchId, $week) {
            DoctorSchedule::query()->where('doctor_id', $doctor->id)->where('branch_id', $branchId)->delete();

            foreach ($week as $weekday => $d) {
                if (! $d['enabled']) {
                    continue;
                }
                DoctorSchedule::create([
                    'doctor_id' => $doctor->id, 'branch_id' => $branchId, 'weekday' => $weekday,
                    'start_time' => $d['start'], 'end_time' => $d['end'],
                    'break_start' => $d['break_start'] ?: null, 'break_end' => $d['break_end'] ?: null,
                    'slot_minutes' => $d['slot'],
                ]);
            }
        });

        return $this->conflicts($doctor, $branchId);
    }

    /** @param  array<string, mixed>  $data */
    public function addTimeOff(Doctor $doctor, array $data, ?int $userId): DoctorTimeOff
    {
        $off = new DoctorTimeOff($data);
        $off->doctor_id = $doctor->id;
        $off->created_by = $userId;
        $off->save();

        return $off;
    }

    public function removeTimeOff(DoctorTimeOff $off): void
    {
        $off->delete();
    }

    /** Future, still-open appointments of the doctor at the branch that the doctor's schedule no longer allows. */
    public function conflicts(Doctor $doctor, int $branchId): int
    {
        $availability = new DoctorAvailabilityService;

        return Appointment::withoutGlobalScope('branch')->open()
            ->where('doctor_id', $doctor->id)->where('branch_id', $branchId)->whereDate('appointment_date', '>=', today()->toDateString())
            ->get()
            ->filter(fn (Appointment $a) => $availability->violation($doctor->id, $branchId, $a->starts_at, $a->ends_at) !== null)
            ->count();
    }
}
