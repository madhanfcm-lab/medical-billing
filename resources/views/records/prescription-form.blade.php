@extends('layouts.app')
@section('title', $rx->exists ? ($rx->version > 1 ? __('Corrected prescription (version :v1)', ['v1' => $rx->version]) : __('Edit prescription draft')) : __('New prescription'))
@section('subtitle', $patient->name.' · '.$patient->uhid)
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('patients.show', $patient) }}">{{ $patient->name }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('records.index', ['patient' => $patient, 'tab' => 'prescriptions']) }}">{{ __('Prescriptions') }}</a></li>
    <li class="breadcrumb-item active">{{ $rx->exists ? __('Draft') : __('New') }}</li>
@endsection
@section('actions')
    <a href="{{ $return ?: route('records.index', ['patient' => $patient, 'tab' => 'prescriptions']) }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>{{ $return ? __('Back to the consultation') : __('Back') }}</a>
@endsection

@section('content')
@php
    $oldItems = old('items');
    $items = is_array($oldItems) ? array_values($oldItems) : ($rx->exists ? $rx->items->map(fn ($i) => $i->only(\App\Models\PatientPrescriptionItem::SNAPSHOT))->all() : (! empty($prefill['items']) ? $prefill['items'] : [[]]));
    $items = $items === [] ? [[]] : $items;
@endphp
{{-- The allergy information comes first: it is on screen before any medicine is entered. --}}
@include('partials.allergy-banner', ['patient' => $patient])

@if ($rx->exists && $rx->version > 1)
    <div class="alert alert-info"><i class="bi bi-journal-check me-1"></i><strong>{{ __('Correction (version :v1)', ['v1' => $rx->version]) }}</strong>@if ($rx->correction_reason): {{ $rx->correction_reason }}@endif.
        {{ __('The original prescription stays on record unchanged. It is marked "superseded" when you finalize this version.') }}</div>
@endif
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ $rx->exists ? route('records.prescriptions.update', [$patient, $rx]) : route('records.prescriptions.store', $patient) }}" novalidate data-rx-form
      data-search-url="{{ route('medicines.search') }}" data-max="{{ config('prescribing.max_items') }}" data-no-match="{{ __('No match in the catalogue. You can keep the name you typed.') }}">
    @csrf @if ($rx->exists) @method('PUT') @endif
    @if ($return)<input type="hidden" name="return" value="{{ $return }}">@endif
    <div class="card mb-3"><div class="card-body row g-3">
        <div class="col-md-3"><label class="form-label" for="rx-date">{{ __('Date') }} <span class="text-danger">*</span></label>
            <input id="rx-date" type="date" name="prescribed_on" class="form-control @error('prescribed_on') is-invalid @enderror" max="{{ today()->toDateString() }}" required value="{{ old('prescribed_on', $rx->prescribed_on?->toDateString() ?? today()->toDateString()) }}">@error('prescribed_on')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label" for="rx-doctor">{{ __('Doctor') }}</label>
            @if ($ownDoctorId)<input type="hidden" name="doctor_id" value="{{ $ownDoctorId }}"><input class="form-control" value="{{ $doctors->firstWhere('id', $ownDoctorId)?->name }}" disabled>
            @else<select id="rx-doctor" name="doctor_id" class="form-select"><option value="">—</option>@foreach ($doctors as $d)<option value="{{ $d->id }}" @selected((int) old('doctor_id', $rx->doctor_id) === $d->id)>{{ $d->name }}</option>@endforeach</select>@endif</div>
        <div class="col-md-5"><label class="form-label" for="rx-visit">{{ __('Visit (optional)') }}</label>
            <select id="rx-visit" name="visit_id" class="form-select"><option value="">{{ __('Not linked') }}</option>@foreach ($visits as $v)<option value="{{ $v->id }}" @selected((int) old('visit_id', $rx->visit_id) === $v->id)>{{ format_date($v->visit_date) }}@if ($v->chief_complaint) · {{ \Illuminate\Support\Str::limit($v->chief_complaint, 40) }}@endif</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label" for="rx-dx">{{ __('Diagnosis') }}</label><input id="rx-dx" name="diagnosis" class="form-control" maxlength="2000" value="{{ old('diagnosis', $rx->diagnosis) }}"></div>
    </div></div>

    @if (! empty($prefill['source']))<div class="alert alert-info py-2"><i class="bi bi-lightning-charge me-1"></i>{{ $prefill['source'] }}</div>@endif
    @if (! $rx->exists && ($myTemplates->isNotEmpty() || $lastIssued))
        <div class="card mb-3"><div class="card-body py-2 d-flex flex-wrap gap-2 align-items-center">
            <span class="small text-muted me-1"><i class="bi bi-lightning-charge"></i> {{ __('Start faster:') }}</span>
            @if ($lastIssued)<a class="btn btn-sm btn-outline-primary" href="{{ route('records.prescriptions.create', array_filter(['patient' => $patient, 'repeat' => 1, 'visit' => request('visit'), 'return' => $return])) }}"><i class="bi bi-arrow-repeat me-1"></i>{{ __('Repeat the last prescription (:v1)', ['v1' => format_date($lastIssued->prescribed_on)]) }}</a>@endif
            @foreach ($myTemplates as $t)<a class="btn btn-sm btn-outline-secondary" href="{{ route('records.prescriptions.create', array_filter(['patient' => $patient, 'template' => $t->id, 'visit' => request('visit'), 'return' => $return])) }}"><i class="bi bi-bookmark-star me-1"></i>{{ $t->name }}@if ($t->shared) <span class="badge bg-light text-muted border">{{ __('shared') }}</span>@endif</a>@endforeach
        </div></div>
    @endif
    <div class="d-flex justify-content-between align-items-center mb-2"><h2 class="h6 mb-0">{{ __('Medicines') }} <span class="text-danger">*</span></h2>
        <a href="{{ route('medicines.index') }}" target="_blank" rel="noopener" class="small">{{ __('Manage the medicine list') }} <i class="bi bi-box-arrow-up-right"></i></a></div>
    <div data-rx-list>
        @foreach ($items as $n => $row)
            @include('records.partials.rx-row', ['i' => $n, 'row' => $row])
        @endforeach
    </div>
    <template data-rx-template>@include('records.partials.rx-row', ['i' => '__INDEX__', 'row' => []])</template>
    <button type="button" class="btn btn-outline-primary mb-3" data-rx-add><i class="bi bi-plus-lg me-1"></i>{{ __('Add another medicine') }}</button>

    <div class="card mb-3"><div class="card-body"><label class="form-label" for="rx-advice">{{ __('Advice to the patient') }}</label><textarea id="rx-advice" name="advice" rows="2" maxlength="4000" class="form-control">{{ old('advice', $rx->advice) }}</textarea></div></div>

    <div class="card mb-3"><div class="card-body py-2 row g-2 align-items-center">
        <div class="col-md-5"><input name="save_template_name" class="form-control form-control-sm @error('save_template_name') is-invalid @enderror" maxlength="100" value="{{ old('save_template_name') }}" placeholder="{{ __('Also save these medicines as a template named… (optional)') }}" aria-label="{{ __('Template name') }}">@error('save_template_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="save_template_shared" id="tpl-shared" value="1" @checked(old('save_template_shared'))><label class="form-check-label small" for="tpl-shared">{{ __('Share with all doctors in this clinic') }}</label></div></div>
        <div class="col-md-3 small text-muted">{{ __('Only the medicines, diagnosis and advice are kept. Never the patient.') }}</div>
    </div></div>

    <div class="alert alert-light border small"><i class="bi bi-shield-check me-1"></i>{{ __('Saving or finalizing a prescription records what the doctor decided. It does not take anything from stock and does not create a bill.') }}</div>

    <div class="d-flex flex-wrap gap-2 mb-5">
        <button type="submit" name="action" value="draft" class="btn btn-outline-primary"><i class="bi bi-save me-1"></i>{{ __('Save draft') }}</button>
        <button type="submit" name="action" value="final" class="btn btn-primary" data-confirm-final="{{ __('A final prescription is locked. To change it later you will start a corrected version; the original stays on record.') }}"><i class="bi bi-check2-circle me-1"></i>{{ __('Save and finalize') }}</button>
    </div>
</form>
@endsection

@push('scripts')
<script>
document.querySelector('[data-confirm-final]').addEventListener('click', function (e) {
    var btn = this; if (btn.dataset.ok) { return; }
    e.preventDefault();
    confirmAction({ title: @json(__('Finalize this prescription?')), text: btn.dataset.confirmFinal, confirmText: @json(__('Yes, finalize')), icon: 'question' }).then(function (ok) {
        if (ok) { btn.dataset.ok = '1'; btn.form.requestSubmit(btn); }
    });
});
</script>
@endpush
