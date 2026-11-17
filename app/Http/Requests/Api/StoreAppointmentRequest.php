<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Appointments\StoreAppointmentRequest as WebStoreAppointmentRequest;

/**
 * Booking over the API follows exactly the rules of the web form (the doctor must be working then, no clashes unless
 * "allow_overlap", slot not in the past, branch rules, the patient visible to you, a walk-in may be registered in the
 * same step), because it IS the web request; only the enquiry / follow-up links (a screen workflow) are not accepted.
 */
class StoreAppointmentRequest extends WebStoreAppointmentRequest
{
    public function rules(): array
    {
        return collect(parent::rules())->except(['enquiry_id', 'follow_up_id'])->all();
    }
}
