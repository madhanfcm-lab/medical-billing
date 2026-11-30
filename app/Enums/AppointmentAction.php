<?php

namespace App\Enums;

use App\Events\AppointmentActivity;

/** What just happened to an appointment. Carried by {@see AppointmentActivity} so notifications can hook in later. */
enum AppointmentAction: string
{
    case Booked = 'booked';
    case Updated = 'updated';
    case Rescheduled = 'rescheduled';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case CheckedIn = 'checked_in';
    case ConsultationStarted = 'consultation_started';
    case Completed = 'completed';
    case NoShow = 'no_show';
}
