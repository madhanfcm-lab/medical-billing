<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\ConfirmationMode;
use App\Http\Requests\Appointments\CalendarAvailabilityRequest;
use App\Http\Requests\Appointments\CalendarEventsRequest;
use App\Http\Requests\Appointments\RescheduleAppointmentRequest;
use App\Http\Requests\Appointments\SlotsRequest;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Enquiry;
use App\Services\AppointmentService;
use App\Services\DoctorAvailabilityService;
use App\Support\CurrentBranch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** The appointment calendar: the page, and the small JSON feeds it asks for as the person moves around. */
class AppointmentCalendarController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $current = app(CurrentBranch::class);

        return view('appointments.calendar', [
            // a doctor sees their own diary only, so there is nothing to filter by
            'doctors' => $user->hasRole('doctor') ? collect() : Doctor::active()->orderBy('name')->get(['id', 'name']),
            // only when looking at every branch is there a choice to make; otherwise the branch picked in the top bar is the calendar's branch
            'branches' => $current->isAll() ? $user->accessibleBranches() : collect(),
            'branchName' => $current->model()?->name,
            'statuses' => AppointmentStatus::cases(),
            'types' => AppointmentType::cases(),
            'modes' => ConfirmationMode::cases(),   // for the confirm pop-up shared with the list
            'serverNow' => now()->format('Y-m-d\TH:i:s'),
            'canManage' => $user->can('appointments.manage'),
            // phone, WhatsApp and walk-in enquiries waiting for someone to book them
            'requests' => $user->can('enquiries.view')
                ? Enquiry::query()->open()->with('branch:id,name')->orderBy('created_at')->limit(8)->get()
                : collect(),
            'requestCount' => $user->can('enquiries.view') ? Enquiry::query()->open()->count() : 0,
        ]);
    }

    /** The appointments between two days, shaped as FullCalendar events. */
    public function events(CalendarEventsRequest $request): JsonResponse
    {
        $user = $request->user();
        $canManage = $user->can('appointments.manage');

        $appointments = Appointment::query()->visibleTo($user)
            ->with(['patient:id,uhid,name,phone', 'doctor:id,name', 'branch:id,name'])
            ->betweenDates($request->fromDate(), $request->toDate())
            ->when($request->filled('doctor_id'), fn ($q) => $q->where('doctor_id', $request->integer('doctor_id')))
            ->when($request->filled('branch_id'), fn ($q) => $q->where('appointments.branch_id', $request->integer('branch_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('appointment_type', $request->input('type')))
            ->orderBy('appointment_date')->orderBy('appointment_time')
            ->limit(2000)->get();

        return response()->json($appointments->map(fn (Appointment $a) => [
            'id' => $a->id,
            'title' => $a->patient->name,
            // local clinic time with no offset on purpose: the calendar shows exactly what is stored
            'start' => $a->starts_at->format('Y-m-d\TH:i:s'),
            'end' => $a->ends_at->format('Y-m-d\TH:i:s'),
            'backgroundColor' => $a->status->color(), 'borderColor' => $a->status->color(),
            'editable' => $canManage && $a->status->isOpen(),
            'classNames' => $a->status->isOpen() ? [] : ['is-closed'],
            'extendedProps' => [
                'number' => $a->booking_number,
                'patient' => $a->patient->name, 'patientUrl' => route('patients.show', $a->patient_id), 'phone' => $a->patient->phone, 'uhid' => $a->patient->uhid,
                'doctor' => $a->doctor->name, 'doctorId' => $a->doctor_id, 'branch' => $a->branch?->name,
                'status' => $a->status->value, 'statusLabel' => $a->status->label(),
                'type' => $a->appointment_type?->label(), 'reason' => $a->reason,
                'minutes' => $a->duration_minutes, 'dateLabel' => $a->appointment_date->format('l, d-m-Y'), 'timeLabel' => $a->time_label,
                'url' => route('appointments.show', $a), 'editUrl' => route('appointments.edit', $a),
                'confirmUrl' => route('appointments.confirm', $a), 'cancelUrl' => route('appointments.cancel', $a),
                'checkInUrl' => route('appointments.check-in', $a), 'completeUrl' => route('appointments.complete', $a), 'noShowUrl' => route('appointments.no-show', $a),
                'isToday' => $a->appointment_date->isToday(), 'isPast' => $a->appointment_date->lt(today()),
                'can' => [
                    'manage' => $user->can('manage', $a), 'complete' => $user->can('complete', $a),
                ],
            ],
        ])->values());
    }

    /** Working hours, breaks and leave of one doctor, as background shading. */
    public function availability(CalendarAvailabilityRequest $request, DoctorAvailabilityService $availability): JsonResponse
    {
        $doctorId = $request->integer('doctor_id');
        $branchId = $request->integer('branch_id') ?: app(CurrentBranch::class)->writeId();

        return response()->json([
            'restricted' => $availability->isRestricted($doctorId),
            'slotMinutes' => (int) ($availability->schedules($doctorId)->where('branch_id', $branchId)->min('slot_minutes') ?: 15),
            'events' => $availability->shading($doctorId, $branchId, Carbon::parse($request->fromDate()), Carbon::parse($request->toDate())),
        ]);
    }

    /** Free start times of one doctor on one day. `slots` is null when the doctor has no schedule (any time is fine). */
    public function slots(SlotsRequest $request, DoctorAvailabilityService $availability): JsonResponse
    {
        $doctorId = $request->integer('doctor_id');
        $minutes = $request->integer('duration') ?: 15;
        $slots = $availability->freeSlots($doctorId, app(CurrentBranch::class)->writeId(), Carbon::parse($request->input('date')), $minutes, $request->integer('ignore') ?: null);

        return response()->json(['restricted' => $slots !== null, 'slots' => $slots, 'minutes' => $minutes]);
    }

    /** Dragging an appointment to another day, time or doctor. */
    public function reschedule(RescheduleAppointmentRequest $request, Appointment $appointment, AppointmentService $appointments): JsonResponse
    {
        $wasConfirmed = $appointment->status === AppointmentStatus::Confirmed;
        $moved = $appointments->reschedule($appointment, $request->slot(), $request->boolean('allow_overlap'));

        return response()->json([
            'success' => true,
            'message' => 'Moved to '.$moved->appointment_date->format('D d-m-Y').' at '.$moved->time_label.'.'
                .($wasConfirmed && $moved->status === AppointmentStatus::Scheduled ? ' It needs to be confirmed with the patient again.' : ''),
        ]);
    }
}
