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

    /**
     * Finish an appointment once the patient has been seen. The front desk can, and so can the doctor it is with
     * (doctors record their own visits, so they close their own appointments).
     */
    public function complete(User $user, Appointment $appointment): bool
    {
        if ($appointment->status !== AppointmentStatus::CheckedIn) {
            return false;
        }

        return $user->can('appointments.manage')
            || ($user->can('visits.manage') && $user->doctorProfile !== null && $appointment->doctor_id === $user->doctorProfile->id);
    }
}
