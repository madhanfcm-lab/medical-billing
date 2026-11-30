<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\ConfirmationMode;
use App\Http\Requests\Appointments\CancelAppointmentRequest;
use App\Http\Requests\Appointments\ConfirmAppointmentRequest;
use App\Http\Requests\Appointments\StoreAppointmentRequest;
use App\Http\Requests\Appointments\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Patient;
use App\Services\AppointmentService;
use App\Services\EnquiryService;
use App\Services\FollowUpService;
use App\Support\Whatsapp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class AppointmentController extends Controller
{
    public const TABS = ['today', 'upcoming', 'confirm', 'all'];

    public function __construct(private readonly AppointmentService $appointments) {}

    public function index(Request $request): View|JsonResponse
    {
        $user = $request->user();
        $tab = in_array($request->input('tab'), self::TABS, true) ? $request->input('tab') : 'today';

        if ($request->ajax()) {
            $query = Appointment::query()->with(['patient:id,uhid,name,phone', 'doctor:id,name', 'confirmer:id,name'])
                ->select('appointments.*')->visibleTo($user)
                ->when($tab === 'today', fn ($q) => $q->onDate(today()->toDateString()))
                ->when($tab === 'upcoming', fn ($q) => $q->open()->whereDate('appointment_date', '>', today()->toDateString()))
                ->when($tab === 'confirm', fn ($q) => $q->needsConfirmation())
                ->when($tab === 'all' && $request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
                ->when($request->filled('doctor_id'), fn ($q) => $q->where('doctor_id', $request->integer('doctor_id')))
                ->when($request->filled('from'), fn ($q) => $q->whereDate('appointment_date', '>=', $request->input('from')))
                ->when($request->filled('to'), fn ($q) => $q->whereDate('appointment_date', '<=', $request->input('to')));

            return DataTables::eloquent($query)
                ->addColumn('when', fn (Appointment $a) => '<a href="'.route('appointments.show', $a).'" class="fw-semibold">'.format_date($a->appointment_date).'</a><div class="small text-muted">'.$a->time_label.'</div>')
                ->addColumn('patient', fn (Appointment $a) => '<a href="'.route('patients.show', $a->patient_id).'">'.e($a->patient->name).'</a><div class="small text-muted">'.e($a->patient->phone).'</div>')
                ->addColumn('doctor', fn (Appointment $a) => e($a->doctor->name))
                ->editColumn('reason', fn (Appointment $a) => e($a->reason ?: '—'))
                ->editColumn('status', fn (Appointment $a) => view('appointments._status', ['appointment' => $a])->render())
                ->addColumn('actions', fn (Appointment $a) => view('appointments._actions', ['appointment' => $a])->render())
                ->filterColumn('patient', fn ($q, $kw) => $q->whereHas('patient', fn ($p) => $p->search($kw)))
                ->filterColumn('reason', fn ($q, $kw) => $q->where('reason', 'like', "%{$kw}%"))
                ->orderColumn('when', fn ($q, $dir) => $q->orderBy('appointment_date', $dir)->orderBy('appointment_time', $dir))
                ->orderColumn('patient', fn ($q, $dir) => $q->orderBy('patient_id', $dir))
                ->rawColumns(['when', 'patient', 'status', 'actions'])
                ->toJson();
        }

        $visible = fn () => Appointment::query()->visibleTo($user);

        return view('appointments.index', [
            'tab' => $tab,
            'counts' => [
                'today' => $visible()->onDate(today()->toDateString())->open()->count(),
                'upcoming' => $visible()->open()->whereDate('appointment_date', '>', today()->toDateString())->count(),
                'confirm' => $visible()->needsConfirmation()->count(),
            ],
            'doctors' => $user->hasRole('doctor') ? collect() : Doctor::active()->orderBy('name')->get(['id', 'name']),
            'statuses' => AppointmentStatus::cases(),
            'modes' => ConfirmationMode::cases(),
        ]);
    }

    public function create(Request $request): View
    {
        $patient = $request->filled('patient') ? Patient::query()->visibleTo($request->user())->find($request->integer('patient')) : null;

        // "Book" from an enquiry: carry over what they asked for.
        $enquiry = $request->filled('enquiry') ? Enquiry::query()->open()->find($request->integer('enquiry')) : null;
        $slotTime = $enquiry?->time_slot ? (config('clinic.enquiry_time_slots')[$enquiry->time_slot] ?? null) : null;

        // "Book appointment" from a follow-up: carry over the patient, doctor and reason.
        $followUp = $request->filled('follow_up') ? FollowUp::query()->with('patient')->find($request->integer('follow_up')) : null;
        $followUp = $followUp?->status->isOpen() ? $followUp : null;
        $patient ??= $followUp?->patient;

        return view('appointments.form', [
            'followUp' => $followUp,
            'enquiry' => $enquiry,
            'appointment' => new Appointment([
                'patient_id' => $patient?->id, 'appointment_date' => $enquiry?->preferred_date && $enquiry->preferred_date->gte(today()) ? $enquiry->preferred_date : today(),
                'appointment_time' => $slotTime, 'duration_minutes' => 15, 'reason' => $followUp?->reason ?? ($enquiry ? trim(($enquiry->treatment ?? '').($enquiry->message ? ' — '.$enquiry->message : ''), ' —') : null),
                'doctor_id' => $followUp?->doctor_id ?? $request->user()->doctorProfile?->id,
            ]),
            'patient' => $patient,
            'doctors' => Doctor::active()->orderBy('name')->get(['id', 'name', 'specialization']),
            'types' => AppointmentType::cases(),
        ]);
    }

    public function store(StoreAppointmentRequest $request): RedirectResponse|JsonResponse
    {
        $appointment = $this->appointments->book($request->details(), $request->boolean('allow_overlap'), $request->newPatient());

        // booked from an enquiry: that enquiry is done with
        if ($request->filled('enquiry_id') && ($enquiry = Enquiry::query()->open()->find($request->integer('enquiry_id')))) {
            app(EnquiryService::class)->booked($enquiry, $appointment);
        }

        // booked from a follow-up: that follow-up is done with
        if ($request->filled('follow_up_id') && ($followUp = FollowUp::query()->find($request->integer('follow_up_id')))) {
            app(FollowUpService::class)->bookedAppointment($followUp, $appointment);
        }

        $message = 'Appointment booked for '.format_date($appointment->appointment_date).' at '.$appointment->time_label.'. It is waiting for the patient to confirm.';

        // From the "Book appointment" pop-up: stay on the page; the message shows when it refreshes.
        if ($request->expectsJson()) {
            session()->flash('success', $message);

            return response()->json(['success' => true, 'message' => $message, 'url' => route('appointments.show', $appointment)]);
        }

        return redirect()->route('appointments.show', $appointment)->with('success', $message);
    }

    public function show(Appointment $appointment): View
    {
        $this->authorize('view', $appointment);
        $appointment->load(['patient', 'doctor', 'visit', 'confirmer', 'creator', 'branch']);

        return view('appointments.show', [
            'appointment' => $appointment,
            'modes' => ConfirmationMode::cases(),
            'whatsapp' => Whatsapp::link($appointment->patient->phone, Whatsapp::appointment($appointment)),
        ]);
    }

    public function edit(Appointment $appointment): View
    {
        $this->authorize('manage', $appointment);

        return view('appointments.form', [
            'appointment' => $appointment->load('patient'),
            'patient' => $appointment->patient,
            'doctors' => Doctor::active()->orderBy('name')->get(['id', 'name', 'specialization']),
            'types' => AppointmentType::cases(),
        ]);
    }

    public function update(UpdateAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        $before = $appointment->status;
        $appointment = $this->appointments->update($appointment, $request->details(), $request->boolean('allow_overlap'));

        $note = $before === AppointmentStatus::Confirmed && $appointment->status === AppointmentStatus::Scheduled
            ? ' The time changed, so it needs to be confirmed with the patient again.' : '';

        return redirect()->route('appointments.show', $appointment)->with('success', 'Appointment updated.'.$note);
    }

    public function confirm(ConfirmAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->appointments->confirm($appointment, ConfirmationMode::from($request->validated('via')), $request->validated('note'));

        return back()->with('success', __('Appointment confirmed.'));
    }

    public function cancel(CancelAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->appointments->cancel($appointment, $request->validated('reason'));

        return back()->with('success', __('Appointment cancelled.'));
    }

    public function noShow(Appointment $appointment): RedirectResponse
    {
        $this->authorize('manage', $appointment);
        $this->appointments->markNoShow($appointment);

        return back()->with('success', __('Marked as no-show.'));
    }

    /**
     * Close the appointment without a finalized consultation: an exception for the doctor it is with or a clinic administrator, with a
     * required reason that goes to the audit log. Normal completion happens when the doctor finalizes the consultation.
     */
    public function complete(\App\Http\Requests\Appointments\CompleteAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->appointments->completeWithoutConsultation($appointment, $request->validated('reason'), $request->user()->id);

        return back()->with('success', __('Appointment completed without a consultation. The reason was recorded.'));
    }

    /** The patient has arrived: open the visit and put them in today's waiting queue, where the doctor takes them. */
    public function checkIn(Appointment $appointment): RedirectResponse
    {
        $this->authorize('manage', $appointment);
        $this->appointments->checkIn($appointment);

        return redirect()->route('appointments.queue')
            ->with('success', $appointment->patient->name.' is checked in and waiting for '.$appointment->doctor->name.'.');
    }

    /** A printable confirmation slip the patient can take home. */
    public function slip(Appointment $appointment): View
    {
        $this->authorize('view', $appointment);

        return view('appointments.slip', ['appointment' => $appointment->load(['patient', 'doctor.department', 'branch', 'confirmer']), 'pdf' => false]);
    }
}
