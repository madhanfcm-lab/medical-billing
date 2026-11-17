<?php

namespace App\Events;

use App\Enums\AppointmentAction;
use App\Models\Appointment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired once an appointment has been booked, moved, confirmed, cancelled, checked in, completed or marked no-show.
 *
 * It is dispatched only after the database transaction commits, so a listener never sees a change that was rolled back.
 * Nothing listens yet on purpose: this is the single place to hang reminders (WhatsApp, SMS, e-mail) later without touching
 * the booking code. A listener gets the appointment and what happened to it.
 */
class AppointmentActivity implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Appointment $appointment, public readonly AppointmentAction $action) {}
}
