<?php

namespace App\Http\Controllers;

use App\Http\Requests\Doctors\StoreDoctorTimeOffRequest;
use App\Http\Requests\Doctors\UpdateDoctorScheduleRequest;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\DoctorTimeOff;
use App\Services\DoctorScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Working days, hours, breaks and leave of one doctor. (Admin: the route needs schedules.manage.) */
class DoctorScheduleController extends Controller
{
    public function __construct(private readonly DoctorScheduleService $schedules) {}

    public function show(Request $request, Doctor $doctor): View
    {
        $branches = Branch::query()->active()->orderBy('name')->get(['id', 'name']);
        $branch = $branches->firstWhere('id', $request->integer('branch')) ?? $branches->first();

        return view('doctors.schedule', [
            'doctor' => $doctor,
            'branches' => $branches,
            'branch' => $branch,
            'week' => $branch ? DoctorSchedule::query()->where('doctor_id', $doctor->id)->where('branch_id', $branch->id)->get()->keyBy('weekday') : collect(),
            'hasAnySchedule' => DoctorSchedule::query()->where('doctor_id', $doctor->id)->exists(),
            'timeOffs' => DoctorTimeOff::query()->with('branch:id,name')->where('doctor_id', $doctor->id)->where('ends_at', '>=', now()->startOfDay())->orderBy('starts_at')->get(),
        ]);
    }

    public function update(UpdateDoctorScheduleRequest $request, Doctor $doctor): RedirectResponse
    {
        $branchId = $request->integer('branch_id');
        $conflicts = $this->schedules->saveWeek($doctor, $branchId, $request->week());

        $message = 'Working hours saved.';
        if ($conflicts > 0) {
            $message .= " {$conflicts} existing upcoming appointment".($conflicts === 1 ? '' : 's').' now fall'.($conflicts === 1 ? 's' : '').' outside these hours: they are left as they are, so please review them on the calendar.';
        }

        return redirect()->route('doctors.schedule', ['doctor' => $doctor, 'branch' => $branchId])->with('success', $message);
    }

    public function storeTimeOff(StoreDoctorTimeOffRequest $request, Doctor $doctor): RedirectResponse
    {
        $this->schedules->addTimeOff($doctor, $request->timeOff(), $request->user()->id);

        return redirect()->route('doctors.schedule', ['doctor' => $doctor, 'branch' => $request->input('current_branch')])->with('success', __('Time off saved. New bookings in that period are now refused.'));
    }

    public function destroyTimeOff(Request $request, DoctorTimeOff $timeOff): RedirectResponse
    {
        $doctor = $timeOff->doctor_id;
        $this->schedules->removeTimeOff($timeOff);

        return redirect()->route('doctors.schedule', ['doctor' => $doctor])->with('success', __('Time off removed.'));
    }
}
