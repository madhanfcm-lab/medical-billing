{{-- "Book appointment" pop-up, used from any page (follow-ups, patient page, enquiries, the + New menu), so nobody is taken away from what they were doing. --}}
@can('appointments.manage')
<div class="modal fade" id="bookApptModal" tabindex="-1" aria-labelledby="bookApptTitle" aria-hidden="true"><div class="modal-dialog modal-lg">
    <form class="modal-content" id="bookApptForm" action="{{ route('appointments.store') }}" method="POST" novalidate>
        @csrf
        <input type="hidden" name="follow_up_id" id="ba_follow_up"><input type="hidden" name="enquiry_id" id="ba_enquiry"><input type="hidden" name="patient_id" id="ba_patient_fixed" disabled>
        <div class="modal-header"><h5 class="modal-title" id="bookApptTitle"><i class="bi bi-calendar-plus me-2"></i>Book appointment</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body row g-3">
            <div class="col-12 d-none" id="baNote"><div class="alert alert-info mb-0 small"></div></div>
            <div class="col-md-7"><label class="form-label" for="ba_patient">Patient <span class="text-danger">*</span></label>
                <select id="ba_patient" name="patient_id" class="form-select js-patient-select" data-url="{{ route('patients.search') }}"></select><div class="invalid-feedback d-block" data-err="patient_id"></div></div>
            <div class="col-md-5"><label class="form-label" for="ba_doctor">Doctor <span class="text-danger">*</span></label>
                <select id="ba_doctor" name="doctor_id" class="form-select"><option value="">Select doctor…</option>@foreach (\App\Models\Doctor::active()->orderBy('name')->get(['id', 'name', 'specialization']) as $d)<option value="{{ $d->id }}">{{ $d->name }}{{ $d->specialization ? ' — '.$d->specialization : '' }}</option>@endforeach</select><div class="invalid-feedback d-block" data-err="doctor_id"></div></div>
            <div class="col-md-4"><label class="form-label" for="ba_date">Date <span class="text-danger">*</span></label><input type="date" id="ba_date" name="appointment_date" class="form-control" min="{{ today()->toDateString() }}" required><div class="invalid-feedback d-block" data-err="appointment_date"></div></div>
            <div class="col-md-4"><label class="form-label" for="ba_time">Time <span class="text-danger">*</span></label><input type="time" id="ba_time" name="appointment_time" class="form-control" required><div class="invalid-feedback d-block" data-err="appointment_time"></div></div>
            <div class="col-md-4"><label class="form-label" for="ba_dur">Slot length</label><select id="ba_dur" name="duration_minutes" class="form-select">@foreach (\App\Http\Requests\Appointments\StoreAppointmentRequest::DURATIONS as $m)<option value="{{ $m }}" @selected($m === 15)>{{ $m }} minutes</option>@endforeach</select></div>
            <div class="col-12"><label class="form-label" for="ba_reason">Reason (optional)</label><input id="ba_reason" name="reason" maxlength="255" class="form-control" placeholder="e.g. Tooth pain, check-up, braces adjustment"><div class="invalid-feedback d-block" data-err="reason"></div></div>
            <div class="col-12 d-none" id="baOverlap"><div class="form-check p-3 border rounded bg-warning-subtle"><input type="checkbox" class="form-check-input ms-0 me-2" name="allow_overlap" id="ba_overlap" value="1"><label class="form-check-label" for="ba_overlap">The doctor already has someone at this time. Book it anyway.</label></div></div>
            <div class="col-12 text-danger small d-none" id="baError" role="alert"></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button><button class="btn btn-primary px-4" id="baSubmit"><i class="bi bi-calendar-check me-1"></i>Book appointment</button></div>
    </form>
</div></div>
@endcan
