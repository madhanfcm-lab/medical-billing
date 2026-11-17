{{-- "Set follow-up" pop-up, used from any page (patient page, visits, EMI plans, the + New menu, the follow-up list). --}}
@can('followups.manage')
@php $isDoctor = auth()->user()->hasRole('doctor'); @endphp
<div class="modal fade" id="followUpModal" tabindex="-1" aria-labelledby="fuTitle" aria-hidden="true"><div class="modal-dialog modal-lg">
    <form class="modal-content" id="followUpForm" action="{{ route('follow-ups.store') }}" method="POST" novalidate>
        @csrf
        <input type="hidden" name="visit_id" id="fu_visit"><input type="hidden" name="emi_plan_id" id="fu_plan"><input type="hidden" name="patient_id" id="fu_patient_fixed" disabled>
        <div class="modal-header"><h5 class="modal-title" id="fuTitle"><i class="bi bi-telephone-plus me-2"></i>{{ __('Set follow-up') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
        <div class="modal-body row g-3">
            <div class="col-12 d-none" id="fuNote"><div class="alert alert-info mb-0 small"></div></div>
            <div class="col-md-7"><label class="form-label" for="fu_patient">{{ __('Patient') }} <span class="text-danger">*</span></label>
                <select id="fu_patient" name="patient_id" class="form-select js-patient-select" data-url="{{ route('patients.search') }}"></select><div class="invalid-feedback d-block" data-err="patient_id"></div></div>
            <div class="col-md-5">
                @if ($isDoctor)<label class="form-label">{{ __('Doctor') }}</label><input class="form-control" disabled value="{{ auth()->user()->doctorProfile?->name ?? 'No doctor profile linked' }}"><div class="invalid-feedback d-block" data-err="doctor_id"></div>
                @else<label class="form-label" for="fu_doctor">{{ __('Doctor') }} <span class="text-danger">*</span></label>
                <select id="fu_doctor" name="doctor_id" class="form-select"><option value="">{{ __('Select doctor…') }}</option>@foreach (\App\Models\Doctor::active()->orderBy('name')->get(['id', 'name', 'specialization']) as $d)<option value="{{ $d->id }}">{{ $d->name }}{{ $d->specialization ? ' — '.$d->specialization : '' }}</option>@endforeach</select><div class="invalid-feedback d-block" data-err="doctor_id"></div>@endif
            </div>
            <div class="col-md-4"><label class="form-label" for="fu_date">{{ __('Date') }} <span class="text-danger">*</span></label><input type="date" id="fu_date" name="follow_up_date" class="form-control" min="{{ today()->toDateString() }}"><div class="invalid-feedback d-block" data-err="follow_up_date"></div></div>
            <div class="col-md-3"><label class="form-label" for="fu_time">{{ __('Time (optional)') }}</label><input type="time" id="fu_time" name="follow_up_time" class="form-control"><div class="invalid-feedback d-block" data-err="follow_up_time"></div></div>
            <div class="col-md-5"><label class="form-label" for="fu_reason">{{ __('Reason / purpose') }} <span class="text-danger">*</span></label><input id="fu_reason" name="reason" maxlength="200" class="form-control" placeholder="{{ __('e.g. Wire adjustment, suture removal') }}"><div class="invalid-feedback d-block" data-err="reason"></div></div>
            <div class="col-12"><label class="form-label" for="fu_notes">{{ __('Notes') }}</label><textarea id="fu_notes" name="notes" rows="2" maxlength="2000" class="form-control"></textarea></div>
            <div class="col-12 text-danger small d-none" id="fuError" role="alert"></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Close') }}</button><button class="btn btn-primary px-4" id="fuSubmit"><i class="bi bi-calendar-check me-1"></i>{{ __('Schedule follow-up') }}</button></div>
    </form>
</div></div>
@endcan
