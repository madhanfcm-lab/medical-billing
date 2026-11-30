<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Http\Requests\Appointments\WalkInRequest;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Services\AppointmentService;
use App\Services\Consultation\ConsultationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Today's OPD queue: who has arrived and is waiting, who is with the doctor, who has been seen. A doctor sees their own patients; the front
 * desk sees everyone. It reads the appointments themselves (one record per patient visit, booked or walk-in), never a second list.
 */
class OpdQueueController extends Controller
{
    public function __construct(private readonly AppointmentService $appointments, private readonly ConsultationService $consultations) {}

    public function index(Request $request): View
    {
        $today = today()->toDateString();
        $base = Appointment::query()->onDate($today)->visibleTo($request->user())->with(['patient:id,name,uhid,phone,gender,date_of_birth', 'doctor:id,name', 'visit:id,patient_id']);

        return view('appointments.queue', [
            'waiting' => (clone $base)->where('status', AppointmentStatus::CheckedIn->value)->orderBy('checked_in_at')->orderBy('id')->get(),
            'inConsultation' => (clone $base)->where('status', AppointmentStatus::InConsultation->value)->orderBy('consultation_started_at')->get(),
            'seen' => (clone $base)->where('status', AppointmentStatus::Completed->value)->latest('updated_at')->limit(15)->get(),
            'expected' => (clone $base)->whereIn('status', AppointmentStatus::openValues())->orderBy('appointment_time')->get(),
            'doctors' => Doctor::active()->orderBy('name')->get(['id', 'name', 'specialization']),
            'types' => AppointmentType::cases(),
        ]);
    }

    /** The doctor takes the next patient: the appointment becomes "In consultation" and the consultation opens. */
    public function start(Appointment $appointment): RedirectResponse
    {
        $this->authorize('startConsultation', $appointment);
        $visit = $appointment->visit()->firstOrFail();

        // Decide where the doctor will write BEFORE the patient is moved to "In consultation": an appointment must never be left in that state
        // with no usable consultation form behind it.
        $target = $this->consultations->target($visit, auth()->user());
        if (! $target['usable']) {
            return redirect()->route('appointments.queue')->with('error', __('There is no consultation form you can use for this visit, so it was not started. Ask the clinic administrator to check your access.'));
        }

        $appointment = $this->appointments->startConsultation($appointment);

        // A safe default exists (the only form, the one already started, or the clinic's main specialty): go straight to it.
        if ($target['specialty'] !== null) {
            return redirect()->route('consultations.show', [$visit, $target['specialty']->value]);
        }

        return redirect()->to(route('visits.show', $visit).'#consultation-panel')
            ->with('info', __(':v1 is with the doctor. Choose which consultation to record.', ['v1' => $appointment->patient->name]));
    }

    public function walkIn(WalkInRequest $request): RedirectResponse
    {
        $visit = $this->appointments->walkIn($request->details(), $request->newPatient());

        return redirect()->route('appointments.queue')->with('success', __(':v1 has been added to the waiting queue.', ['v1' => $visit->patient->name]));
    }
}
