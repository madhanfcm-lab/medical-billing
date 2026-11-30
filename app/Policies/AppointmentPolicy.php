<?php

namespace App\Policies;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;

class AppointmentPolicy
{
    public function view(User $user, Appointment $appointment): bool
    {
        return $user->can('appointments.view')
            && (! $user->hasRole('doctor') || $appointment->doctor_id === $user->doctorProfile?->id);
    }

    /** Confirm, move, cancel, check in: only while the appointment is still open. */
    public function manage(User $user, Appointment $appointment): bool
    {
        return $user->can('appointments.manage') && $appointment->status->isOpen();
    }

    /** The doctor takes the next patient from the queue: only the doctor it is with (or someone who may write consultations for the clinic). */
    public function startConsultation(User $user, Appointment $appointment): bool
    {
        if (! $appointment->status->isArrived() || ! $user->can('consultations.manage')) {
            return false;
        }

        return ! $user->hasRole('doctor') || ($user->doctorProfile !== null && $appointment->doctor_id === $user->doctorProfile->id);
    }

    /**
     * Close an arrived appointment WITHOUT a finalized consultation (an exception, always with a reason and always audited). The normal way an
     * appointment completes is the doctor finalizing the consultation, so the front desk can not do this: only the doctor it is with, or a clinic
     * administrator (for a visit that will never have a consultation, e.g. a dental or procedure-only visit).
     */
    public function complete(User $user, Appointment $appointment): bool
    {
        if (! $appointment->status->isArrived()) {
            return false;
        }
        if ($user->hasRole('admin')) {
            return $user->can('appointments.manage');
        }

        return $user->can('visits.manage') && $user->doctorProfile !== null && $appointment->doctor_id === $user->doctorProfile->id;
    }
}
