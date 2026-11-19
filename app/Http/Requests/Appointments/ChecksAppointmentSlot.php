<?php

namespace App\Http\Requests\Appointments;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Carbon;

/** The two checks every request that picks a day and a time shares. */
trait ChecksAppointmentSlot
{
    /** @param  bool  $checkPast  false when the day and time are unchanged (editing the reason or doctor of an appointment that has begun) */
    protected function checkSlot(Validator $v, int $minutes, bool $checkPast = true): void
    {
        if ($v->errors()->isNotEmpty()) {
            return;
        }

        $date = (string) $this->input('appointment_date');
        $time = (string) $this->input('appointment_time');

        if ($checkPast && $date === today()->toDateString() && $time < now()->format('H:i')) {
            $v->errors()->add('appointment_time', __('That time has already passed today. Choose a later time.'));

            return;
        }

        if (! Carbon::parse($date.' '.$time)->addMinutes($minutes)->isSameDay(Carbon::parse($date))) {
            $v->errors()->add('appointment_time', __('The appointment would run past midnight. Choose an earlier time or a shorter slot.'));
        }
    }
}
