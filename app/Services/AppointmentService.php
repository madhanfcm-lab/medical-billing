<?php

namespace App\Services;

use App\Enums\AppointmentAction;
use App\Enums\AppointmentStatus;
use App\Enums\ConfirmationMode;
use App\Events\AppointmentActivity;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Visit;
use App\Support\CurrentBranch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentService
{
    public function __construct(private readonly NumberGenerator $numbers) {}

    /**
     * Book a slot. It starts as "awaiting confirmation" until someone rings or messages the patient.
     * The doctor must be working then (hours, break, leave); a doctor can only be in one place, so an overlapping booking
     * is refused unless the front desk says "book anyway".
     *
     * A walk-in who is not registered yet can be registered in the same step (`$newPatient`): it happens in the same
     * transaction, so a refused booking never leaves a half-registered patient behind.
     *
     * @param  array<string, mixed>  $data  validated input (see StoreAppointmentRequest)
     * @param  array<string, mixed>|null  $newPatient  name, gender and phone of a patient to register first
     */
    public function book(array $data, bool $allowOverlap = false, ?array $newPatient = null): Appointment
    {
        $data = $this->withSecondsOnTime($data);
        $appointment = DB::transaction(function () use ($data, $allowOverlap, $newPatient) {
            $this->lockDoctor((int) $data['doctor_id']);
            $this->guardAvailability($data, app(CurrentBranch::class)->writeId());
            $this->guardClash($data, null, $allowOverlap);

            if ($newPatient) {
                $data['patient_id'] = app(PatientService::class)->create($newPatient)->id;
            }

            $appointment = new Appointment($data);
            $appointment->booking_number = $this->numbers->next('appointment', 'APT');
            $appointment->status = AppointmentStatus::Scheduled;
            $appointment->save();

            return $appointment;
        });

        AppointmentActivity::dispatch($appointment, AppointmentAction::Booked);

        return $appointment;
    }

    /**
     * Change the details. Moving a confirmed appointment to another day, time or doctor means the patient has to be
     * asked again, so it goes back to "awaiting confirmation".
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Appointment $appointment, array $data, bool $allowOverlap = false): Appointment
    {
        [$appointment, $moved] = $this->apply($appointment, $data, $allowOverlap);
        AppointmentActivity::dispatch($appointment, $moved ? AppointmentAction::Rescheduled : AppointmentAction::Updated);

        return $appointment;
    }

    /**
     * Move an appointment to another day, time or doctor (what dragging it on the calendar does). It follows exactly the
     * same rules as editing it, and keeps the length, reason and type.
     *
     * @param  array{appointment_date: string, appointment_time: string, doctor_id?: int|string|null}  $slot
     */
    public function reschedule(Appointment $appointment, array $slot, bool $allowOverlap = false): Appointment
    {
        $data = [
            'doctor_id' => (int) ($slot['doctor_id'] ?? $appointment->doctor_id),
            'appointment_date' => $slot['appointment_date'], 'appointment_time' => $slot['appointment_time'],
            'duration_minutes' => $appointment->duration_minutes,
        ];

        [$appointment, $moved] = $this->apply($appointment, $data, $allowOverlap, requireOpen: true);
        if ($moved) {
            AppointmentActivity::dispatch($appointment, AppointmentAction::Rescheduled);
        }

        return $appointment;
    }

    public function confirm(Appointment $appointment, ConfirmationMode $mode, ?string $note = null): Appointment
    {
        return $this->transition($appointment, AppointmentAction::Confirmed, fn (Appointment $a) => $a->forceFill([
            'status' => AppointmentStatus::Confirmed,
            'confirmed_at' => now(), 'confirmed_by' => auth()->id(),
            'confirmed_via' => $mode, 'confirmation_note' => $note,
        ]));
    }

    public function cancel(Appointment $appointment, string $reason): Appointment
    {
        return $this->transition($appointment, AppointmentAction::Cancelled, fn (Appointment $a) => $a->forceFill([
            'status' => AppointmentStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => $reason,
        ]));
    }

    /** The slot passed and the patient did not come. */
    public function markNoShow(Appointment $appointment): Appointment
    {
        if ($appointment->appointment_date->isFuture()) {
            throw ValidationException::withMessages(['status' => __('This appointment is still in the future.')]);
        }

        return $this->transition($appointment, AppointmentAction::NoShow, fn (Appointment $a) => $a->forceFill(['status' => AppointmentStatus::NoShow]));
    }

    /** The patient has arrived: open today's visit with the same doctor and reason, and link the two. */
    public function checkIn(Appointment $appointment): Visit
    {
        $locked = null;
        $visit = DB::transaction(function () use ($appointment, &$locked) {
            $locked = Appointment::query()->whereKey($appointment->getKey())->lockForUpdate()->firstOrFail();
            $this->assertOpen($locked);

            if (! $locked->appointment_date->isToday()) {
                throw ValidationException::withMessages(['status' => 'This appointment is on '.format_date($locked->appointment_date).'. You can check the patient in on that day.']);
            }

            $visit = Visit::create([
                'patient_id' => $locked->patient_id, 'doctor_id' => $locked->doctor_id,
                'visit_date' => today(), 'chief_complaint' => $locked->reason,
            ]);
            $locked->forceFill(['status' => AppointmentStatus::CheckedIn, 'visit_id' => $visit->id])->save();

            return $visit;
        });

        AppointmentActivity::dispatch($locked, AppointmentAction::CheckedIn);

        return $visit;
    }

    /** The patient has been seen: only an appointment where they have already arrived can be completed. */
    public function complete(Appointment $appointment): Appointment
    {
        $locked = DB::transaction(function () use ($appointment) {
            $locked = Appointment::query()->whereKey($appointment->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== AppointmentStatus::CheckedIn) {
                throw ValidationException::withMessages(['status' => __('Only an appointment where the patient has arrived can be completed.')]);
            }
            $locked->forceFill(['status' => AppointmentStatus::Completed])->save();

            return $locked;
        });

        AppointmentActivity::dispatch($locked, AppointmentAction::Completed);

        return $locked;
    }

    /**
     * The shared body of update() and reschedule(): lock the doctor (so two desks can not book the same slot at once), check the
     * doctor is working then, check nobody else has them, then save.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: Appointment, 1: bool} the appointment and whether its day, time or doctor changed
     */
    private function apply(Appointment $appointment, array $data, bool $allowOverlap, bool $requireOpen = false): array
    {
        $data = $this->withSecondsOnTime($data);

        return DB::transaction(function () use ($appointment, $data, $allowOverlap, $requireOpen) {
            $this->lockDoctor((int) $data['doctor_id']);

            if ($requireOpen) {
                $appointment = Appointment::query()->whereKey($appointment->getKey())->lockForUpdate()->firstOrFail();
                $this->assertOpen($appointment);
            }

            $this->guardAvailability($data, (int) $appointment->branch_id);
            $this->guardClash($data, $appointment, $allowOverlap);

            $appointment->fill($data);
            $moved = $appointment->isDirty(['appointment_date', 'appointment_time', 'doctor_id']);

            if ($moved && $appointment->status === AppointmentStatus::Confirmed) {
                $appointment->forceFill([
                    'status' => AppointmentStatus::Scheduled,
                    'confirmed_at' => null, 'confirmed_by' => null, 'confirmed_via' => null, 'confirmation_note' => null,
                ]);
            }
            $appointment->save();

            return [$appointment, $moved];
        });
    }

    /**
     * Forms send "10:30" but MySQL hands a TIME column back as "10:30:00". Without one format the two never compare equal, so every edit
     * of an appointment looked like a move (and un-confirmed it). Times are always kept as "HH:MM:SS".
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withSecondsOnTime(array $data): array
    {
        if (isset($data['appointment_time']) && is_string($data['appointment_time']) && preg_match('/^\d{2}:\d{2}$/', $data['appointment_time'])) {
            $data['appointment_time'] .= ':00';
        }

        return $data;
    }

    private function transition(Appointment $appointment, AppointmentAction $action, callable $apply): Appointment
    {
        $locked = DB::transaction(function () use ($appointment, $apply) {
            $locked = Appointment::query()->whereKey($appointment->getKey())->lockForUpdate()->firstOrFail();
            $this->assertOpen($locked);
            $apply($locked);
            $locked->save();

            return $locked;
        });

        AppointmentActivity::dispatch($locked, $action);

        return $locked;
    }

    private function assertOpen(Appointment $appointment): void
    {
        if (! $appointment->status->isOpen()) {
            throw ValidationException::withMessages(['status' => 'This appointment is already '.strtolower($appointment->status->label()).'.']);
        }
    }

    /**
     * Every booking, move and reschedule of one doctor goes through this lock, one after the other. Without it two people
     * could both see the slot as free and both save. (The lock is held until the surrounding transaction commits.)
     */
    private function lockDoctor(int $doctorId): void
    {
        Doctor::query()->whereKey($doctorId)->lockForUpdate()->first(['id']);
    }

    /** Is the doctor working then: weekday, hours, break and leave at the branch of the appointment? */
    private function guardAvailability(array $data, ?int $branchId): void
    {
        if ($branchId === null) {
            return;
        }

        $start = Carbon::parse($data['appointment_date'].' '.$data['appointment_time']);
        $end = $start->copy()->addMinutes((int) ($data['duration_minutes'] ?? 15));

        $why = app(DoctorAvailabilityService::class)->violation((int) $data['doctor_id'], $branchId, $start, $end);
        if ($why) {
            throw ValidationException::withMessages(['appointment_time' => $why]);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function guardClash(array $data, ?Appointment $ignore, bool $allowOverlap): void
    {
        if ($allowOverlap) {
            return;
        }

        $start = Carbon::parse($data['appointment_date'].' '.$data['appointment_time']);
        $end = $start->copy()->addMinutes((int) ($data['duration_minutes'] ?? 15));

        // Doctors are shared by every branch, so a clash in another branch counts too.
        $clash = Appointment::withoutGlobalScope('branch')->open()
            ->where('doctor_id', $data['doctor_id'])->whereDate('appointment_date', $data['appointment_date'])
            ->when($ignore, fn ($q) => $q->whereKeyNot($ignore->id))
            ->get()
            ->first(fn (Appointment $a) => $a->starts_at->lt($end) && $a->ends_at->gt($start));

        if ($clash) {
            // A booking in another branch is real but its patient is not ours to show.
            $who = $clash->branch_id === app(CurrentBranch::class)->writeId() ? $clash->patient->name : 'a patient at another branch';

            throw ValidationException::withMessages([
                'appointment_time' => "The doctor already has {$who} from {$clash->time_label} to {$clash->ends_at->format('h:i A')}. Pick another time, or tick “Book anyway”.",
            ])->errorBag('default');
        }
    }
}
