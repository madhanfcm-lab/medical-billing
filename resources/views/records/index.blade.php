@extends('layouts.app')
@section('title', 'Medical record · '.$patient->name)
@section('hide-header', '1')

@php
    $me = auth()->id();
    $mayModify = fn ($record) => $isAdmin || ($record->created_by !== null && (int) $record->created_by === (int) $me);
    $tabs = collect();
    if ($canRecords) {
        $tabs = $tabs->merge(['summary' => 'Summary & history', 'conditions' => 'Conditions', 'medications' => 'Medications', 'notes' => 'Notes & diagnosis', 'prescriptions' => 'Prescriptions']);
    }
    if ($canDocuments) { $tabs['documents'] = 'Documents'; }
    if ($canRecords && ! empty($trends)) { $tabs['trends'] = 'Trends'; }
    if ($canRecords) { $tabs['timeline'] = 'Timeline'; }
    $visitLabel = fn ($v) => format_date($v->visit_date).' · '.($v->doctor?->name ?? '—').' · '.\Illuminate\Support\Str::limit($v->chief_complaint, 40);
@endphp

@section('content')
<nav aria-label="{{ __('breadcrumb') }}" class="mb-3"><ol class="breadcrumb mb-0">
    <li class="breadcrumb-item"><a href="{{ route('patients.index') }}">{{ __('Patients') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('patients.show', $patient) }}">{{ $patient->uhid }}</a></li>
    <li class="breadcrumb-item active">{{ __('Medical record') }}</li>
</ol></nav>

<div class="card mb-4 records-head">
    <div class="card-body d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div>
            <h1 class="h4 mb-1"><i class="bi bi-journal-medical me-2 text-primary"></i>{{ $patient->name }}</h1>
            <div class="d-flex flex-wrap gap-2">
                <span class="chip chip-brand"><i class="bi bi-upc-scan"></i>{{ $patient->uhid }}</span>
                <span class="chip"><i class="bi bi-person"></i>{{ $patient->gender->label() }}@if ($patient->ageText()) · {{ $patient->ageText() }}@endif</span>
                @if ($patient->blood_group)<span class="chip"><i class="bi bi-droplet-half"></i>{{ $patient->blood_group->value }}</span>@endif
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap align-items-start">
            @can('investigations.view')<a href="{{ route('investigations.patient', $patient) }}" class="btn btn-outline-primary"><i class="bi bi-clipboard2-pulse me-1"></i>{{ __('Investigations') }}</a>@endcan
            <a href="{{ route('patients.show', $patient) }}" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>{{ __('Back to patient') }}</a>
        </div>
    </div>
    <div class="card-body pt-0">@include('partials.allergy-banner', ['patient' => $patient, 'compact' => true])</div>
</div>

@if ($errors->any() && ! old('_modal') && ! old('allergies') && ! old('medical_history'))
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<div class="card">
    <div class="card-header pb-0 border-0">
        <ul class="nav nav-tabs" role="tablist" id="recordsTabs">
            @foreach ($tabs as $key => $label)
                <li class="nav-item" role="presentation">
                    <button class="nav-link @if ($key === $tab) active @endif" data-bs-toggle="tab" data-bs-target="#rec-{{ $key }}" data-records-tab="{{ $key }}" type="button" role="tab">{{ $label }}</button>
                </li>
            @endforeach
        </ul>
    </div>
    <div class="card-body tab-content">

        @if ($canRecords)
        {{-- ───────── Summary & history ───────── --}}
        <div class="tab-pane fade @if ($tab === 'summary') show active @endif" id="rec-summary" role="tabpanel">
            <div class="row g-4">
                <div class="col-lg-8">
                    @if ($canManage)
                        <form method="POST" action="{{ route('records.profile.update', $patient) }}" class="records-form">
                            @csrf @method('PUT')
                            @if ($errors->hasAny(['allergies', 'allergy_none_known', 'medical_history', 'surgical_history', 'family_history', 'notes']))
                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                            @endif
                            <div class="mb-3">
                                <label for="rec-allergies" class="form-label">{{ __('Allergies') }} <span class="text-muted small">{{ __('(shown to the whole team as a medical alert)') }}</span></label>
                                <textarea id="rec-allergies" name="allergies" rows="2" maxlength="1000" class="form-control" placeholder="{{ __('e.g. Penicillin, latex, local anaesthetic') }}">{{ old('allergies', $patient->allergies) }}</textarea>
                                <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="allergy_none_known" id="rec-allergy-none" value="1" @checked(old('allergy_none_known', $patient->allergyState() === 'none_known'))>
                                    <label class="form-check-label" for="rec-allergy-none">{{ __('I asked the patient: no known allergies') }}</label></div>
                                <div class="form-check"><input class="form-check-input" type="checkbox" name="allergies_reviewed" id="rec-allergy-reviewed" value="1">
                                    <label class="form-check-label" for="rec-allergy-reviewed">{{ __('I have reviewed the allergy information with the patient today') }}</label></div>
                                @error('allergy_none_known')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                <div class="form-text">{{ __('Leaving this empty means "not recorded", not "no allergies".') }}</div>
                            </div>
                            <div class="mb-3">
                                <label for="rec-history" class="form-label">{{ __('Relevant medical history') }}</label>
                                <textarea id="rec-history" name="medical_history" rows="3" maxlength="4000" class="form-control">{{ old('medical_history', $profile?->medical_history) }}</textarea>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label for="rec-surgical" class="form-label">{{ __('Previous surgeries') }}</label>
                                    <textarea id="rec-surgical" name="surgical_history" rows="3" maxlength="4000" class="form-control">{{ old('surgical_history', $profile?->surgical_history) }}</textarea>
                                </div>
                                <div class="col-md-6">
                                    <label for="rec-family" class="form-label">{{ __('Family history') }}</label>
                                    <textarea id="rec-family" name="family_history" rows="3" maxlength="4000" class="form-control">{{ old('family_history', $profile?->family_history) }}</textarea>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="rec-notes" class="form-label">{{ __('Other notes') }}</label>
                                <textarea id="rec-notes" name="notes" rows="2" maxlength="4000" class="form-control">{{ old('notes', $profile?->notes) }}</textarea>
                            </div>
                            <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>{{ __('Save history') }}</button>
                            @if ($profile)<span class="text-muted small ms-2">{{ __('Last updated :v1', ['v1' => format_datetime($profile->updated_at)]) }}</span>@endif
                        </form>
                    @else
                        @foreach (['Allergies' => $patient->allergies, 'Relevant medical history' => $profile?->medical_history, 'Previous surgeries' => $profile?->surgical_history, 'Family history' => $profile?->family_history, 'Other notes' => $profile?->notes] as $label => $text)
                            <div class="mb-3"><div class="text-muted small fw-semibold">{{ $label }}</div><div class="records-text">{{ $text ?: '—' }}</div></div>
                        @endforeach
                    @endif
                </div>
                <div class="col-lg-4">
                    <div class="records-side">
                        <div class="fw-semibold mb-2">{{ __('At a glance') }}</div>
                        <dl class="records-glance">
                            <dt>{{ __('Blood group') }}</dt><dd>{{ $patient->blood_group?->value ?? '—' }}</dd>
                            <dt>{{ __('Emergency contact') }}</dt>
                            <dd>@if ($patient->emergency_contact_name || $patient->emergency_contact_phone){{ $patient->emergency_contact_name }} @if ($patient->emergency_contact_phone)<a href="tel:{{ $patient->emergency_contact_phone }}">{{ $patient->emergency_contact_phone }}</a>@endif @else — @endif</dd>
                            <dt>{{ __('Active conditions') }}</dt>
                            <dd>@forelse ($conditions->where('status.value', '!=', 'resolved') as $c)<span class="badge {{ $c->status->badge() }} me-1">{{ $c->name }}</span>@empty — @endforelse</dd>
                            <dt>{{ __('Current medications') }}</dt>
                            <dd>@forelse ($medications->where('is_current', true) as $m)<span class="badge bg-light text-dark border me-1">{{ $m->name }}</span>@empty — @endforelse</dd>
                        </dl>
                        @can('patients.manage')<a href="{{ route('patients.edit', $patient) }}" class="small">{{ __('Edit blood group / emergency contact') }}</a>@endcan
                    </div>
                </div>
            </div>
        </div>

        {{-- ───────── Conditions ───────── --}}
        <div class="tab-pane fade @if ($tab === 'conditions') show active @endif" id="rec-conditions" role="tabpanel">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 mb-0">{{ __('Existing medical conditions') }}</h2>
                @if ($canManage)<button class="btn btn-sm btn-primary" data-records-open="conditionModal" data-action="{{ route('records.conditions.store', $patient) }}" data-method="POST" data-title="{{ __('Add condition') }}"><i class="bi bi-plus-lg me-1"></i>{{ __('Add condition') }}</button>@endif
            </div>
            @if ($conditions->isEmpty())
                @include('partials.empty', ['icon' => 'bi-heart-pulse', 'text' => __('No conditions recorded.')])
            @else
                <div class="table-responsive"><table class="table table-sm align-middle">
                    <thead><tr><th>{{ __('Condition') }}</th><th>{{ __('Status') }}</th><th>{{ __('Diagnosed') }}</th><th>{{ __('Notes') }}</th><th></th></tr></thead>
                    <tbody>@foreach ($conditions as $c)
                        <tr>
                            <td class="fw-semibold">{{ $c->name }}</td>
                            <td><span class="badge {{ $c->status->badge() }}">{{ $c->status->label() }}</span></td>
                            <td>{{ $c->diagnosed_on ? format_date($c->diagnosed_on) : '—' }}</td>
                            <td class="records-text small">{{ $c->notes }}</td>
                            <td class="text-end text-nowrap">
                                @if ($canManage)
                                    <button class="btn btn-sm btn-light" title="{{ __('Edit') }}" data-records-open="conditionModal" data-action="{{ route('records.conditions.update', [$patient, $c]) }}" data-method="PUT" data-title="{{ __('Edit condition') }}"
                                            data-values="{{ json_encode(['name' => $c->name, 'status' => $c->status->value, 'diagnosed_on' => $c->diagnosed_on?->toDateString(), 'notes' => $c->notes]) }}"><i class="bi bi-pencil"></i></button>
                                    <button class="btn btn-sm btn-light text-danger js-action" title="{{ __('Remove') }}" data-url="{{ route('records.conditions.destroy', [$patient, $c]) }}" data-method="DELETE" data-title="Remove {{ e($c->name) }}?" data-text="The change is kept in the audit log." data-confirm="Yes, remove"><i class="bi bi-trash"></i></button>
                                @endif
                            </td>
                        </tr>
                    @endforeach</tbody>
                </table></div>
            @endif
        </div>

        {{-- ───────── Medications ───────── --}}
        <div class="tab-pane fade @if ($tab === 'medications') show active @endif" id="rec-medications" role="tabpanel">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 mb-0">{{ __('Medicines the patient takes') }}</h2>
                @if ($canManage)<button class="btn btn-sm btn-primary" data-records-open="medicationModal" data-action="{{ route('records.medications.store', $patient) }}" data-method="POST" data-title="{{ __('Add medication') }}" data-values="{{ json_encode(['is_current' => true]) }}"><i class="bi bi-plus-lg me-1"></i>{{ __('Add medication') }}</button>@endif
            </div>
            @if ($medications->isEmpty())
                @include('partials.empty', ['icon' => 'bi-capsule', 'text' => __('No medications recorded. Prescriptions written here are listed separately.')])
            @else
                <div class="table-responsive"><table class="table table-sm align-middle">
                    <thead><tr><th>{{ __('Medicine') }}</th><th>{{ __('Dose') }}</th><th>{{ __('How often') }}</th><th>{{ __('Since') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody>@foreach ($medications as $m)
                        <tr>
                            <td class="fw-semibold">{{ $m->name }}@if ($m->notes)<div class="small text-muted fw-normal records-text">{{ $m->notes }}</div>@endif</td>
                            <td>{{ $m->dosage ?: '—' }}</td>
                            <td>{{ $m->frequency ?: '—' }}</td>
                            <td>{{ $m->started_on ? format_date($m->started_on) : '—' }}</td>
                            <td>@if ($m->is_current)<span class="badge bg-success">{{ __('Current') }}</span>@else<span class="badge bg-secondary">{{ __('Stopped:v1', ['v1' => $m->stopped_on ? ' '.format_date($m->stopped_on) : '']) }}</span>@endif</td>
                            <td class="text-end text-nowrap">
                                @if ($canManage)
                                    <button class="btn btn-sm btn-light" title="{{ __('Edit') }}" data-records-open="medicationModal" data-action="{{ route('records.medications.update', [$patient, $m]) }}" data-method="PUT" data-title="{{ __('Edit medication') }}"
                                            data-values="{{ json_encode(['name' => $m->name, 'dosage' => $m->dosage, 'frequency' => $m->frequency, 'started_on' => $m->started_on?->toDateString(), 'stopped_on' => $m->stopped_on?->toDateString(), 'is_current' => $m->is_current, 'notes' => $m->notes]) }}"><i class="bi bi-pencil"></i></button>
                                    <button class="btn btn-sm btn-light text-danger js-action" title="{{ __('Remove') }}" data-url="{{ route('records.medications.destroy', [$patient, $m]) }}" data-method="DELETE" data-title="Remove {{ e($m->name) }}?" data-text="The change is kept in the audit log." data-confirm="Yes, remove"><i class="bi bi-trash"></i></button>
                                @endif
                            </td>
                        </tr>
                    @endforeach</tbody>
                </table></div>
            @endif
        </div>

        {{-- ───────── Notes & diagnosis ───────── --}}
        <div class="tab-pane fade @if ($tab === 'notes') show active @endif" id="rec-notes" role="tabpanel">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 mb-0">{{ __('Observations, clinical notes and diagnoses') }}</h2>
                @if ($canManage)<button class="btn btn-sm btn-primary" data-records-open="noteModal" data-action="{{ route('records.notes.store', $patient) }}" data-method="POST" data-title="{{ __('Add note') }}" data-values="{{ json_encode(['noted_on' => today()->toDateString(), 'type' => 'clinical_note', 'doctor_id' => $ownDoctorId]) }}"><i class="bi bi-plus-lg me-1"></i>{{ __('Add note') }}</button>@endif
            </div>
            @forelse ($notes as $n)
                <div class="records-item">
                    <div class="d-flex justify-content-between gap-2 flex-wrap">
                        <div>
                            <span class="badge {{ $n->type->badge() }}">{{ $n->type->label() }}</span>
                            @if ($n->title)<strong class="ms-1">{{ $n->title }}</strong>@endif
                            <div class="small text-muted">{{ format_date($n->noted_on) }}@if ($n->doctor) · {{ $n->doctor->name }}@endif @if ($n->visit) {{ __('· visit of :v1', ['v1' => format_date($n->visit->visit_date)]) }}@endif @if ($n->creator) {{ __('· entered by :v1', ['v1' => $n->creator->name]) }}@endif</div>
                        </div>
                        @if ($canManage && $mayModify($n))
                            <div class="text-nowrap">
                                <button class="btn btn-sm btn-light" title="{{ __('Edit') }}" data-records-open="noteModal" data-action="{{ route('records.notes.update', [$patient, $n]) }}" data-method="PUT" data-title="{{ __('Edit note') }}"
                                        data-values="{{ json_encode(['type' => $n->type->value, 'title' => $n->title, 'body' => $n->body, 'noted_on' => $n->noted_on->toDateString(), 'doctor_id' => $n->doctor_id, 'visit_id' => $n->visit_id]) }}"><i class="bi bi-pencil"></i></button>
                                <button class="btn btn-sm btn-light text-danger js-action" title="{{ __('Remove') }}" data-url="{{ route('records.notes.destroy', [$patient, $n]) }}" data-method="DELETE" data-title="{{ __('Remove this note?') }}" data-text="The removal is kept in the audit log." data-confirm="Yes, remove"><i class="bi bi-trash"></i></button>
                            </div>
                        @endif
                    </div>
                    <div class="records-text mt-2">{{ $n->body }}</div>
                </div>
            @empty
                @include('partials.empty', ['icon' => 'bi-file-earmark-medical', 'text' => __('No notes yet.')])
            @endforelse

            @if ($visitNotes->isNotEmpty())
                <h3 class="h6 mt-4">{{ __('From recorded visits') }}</h3>
                @foreach ($visitNotes as $v)
                    <div class="records-item records-item-visit">
                        <div class="small text-muted"><a href="{{ route('visits.show', $v) }}">{{ __('Visit of :v1', ['v1' => format_date($v->visit_date)]) }}</a> · {{ $v->doctor?->name }} · {{ $v->chief_complaint }}</div>
                        @if ($v->diagnosis)<div class="records-text"><strong>{{ __('Diagnosis:') }}</strong> {{ $v->diagnosis }}</div>@endif
                        @if ($v->treatment_given)<div class="records-text"><strong>{{ __('Treatment:') }}</strong> {{ $v->treatment_given }}</div>@endif
                        @if ($v->notes)<div class="records-text"><strong>{{ __('Notes:') }}</strong> {{ $v->notes }}</div>@endif
                    </div>
                @endforeach
            @endif
        </div>

        {{-- ───────── Prescriptions ───────── --}}
        <div class="tab-pane fade @if ($tab === 'prescriptions') show active @endif" id="rec-prescriptions" role="tabpanel">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 mb-0">{{ __('Prescriptions') }}</h2>
                @if ($canPrescribe)<a class="btn btn-sm btn-primary" href="{{ route('records.prescriptions.create', $patient) }}"><i class="bi bi-plus-lg me-1"></i>{{ __('New prescription') }}</a>@endif
            </div>
            @php $pharmacyOn = app(\App\Services\PharmacyService::class)->enabled(); @endphp
            @forelse ($prescriptions as $rx)
                @php $replacement = $rx->isSuperseded() ? $prescriptions->firstWhere('supersedes_id', $rx->id) : null; @endphp
                <div class="records-item @if ($rx->isSuperseded()) opacity-75 @endif">
                    <div class="d-flex justify-content-between gap-2 flex-wrap">
                        <div>
                            <strong>{{ format_date($rx->prescribed_on) }}</strong>
                            <span class="badge {{ $rx->isDraft() ? 'bg-warning text-dark' : ($rx->isSuperseded() ? 'bg-secondary' : 'bg-success') }} ms-1">{{ $rx->statusLabel() }}@if ($rx->version > 1) · {{ __('version :v1', ['v1' => $rx->version]) }}@endif</span>
                            <span class="small text-muted">@if ($rx->doctor) · {{ $rx->doctor->name }}@endif @if ($rx->visit) {{ __('· visit of :v1', ['v1' => format_date($rx->visit->visit_date)]) }}@endif</span>
                            @if ($rx->version > 1)<div class="small text-muted">{{ __('Corrects an earlier version') }}@if ($rx->correction_reason): “{{ $rx->correction_reason }}”@endif</div>@endif
                            @if ($rx->isSuperseded())<div class="small text-muted">{{ __('Replaced by a corrected version') }}@if ($replacement) ({{ __('version :v1, :v2', ['v1' => $replacement->version, 'v2' => format_date($replacement->prescribed_on)]) }})@endif. {{ __('Kept unchanged for the record.') }}</div>@endif
                            @if ($rx->diagnosis)<div class="small records-text"><strong>{{ __('Diagnosis:') }}</strong> {{ $rx->diagnosis }}</div>@endif
                        </div>
                        <div class="text-nowrap d-flex gap-1 align-items-start flex-wrap">
                            <a class="btn btn-sm btn-light" target="_blank" rel="noopener" title="{{ __('Print') }}" href="{{ route('records.prescriptions.print', [$patient, $rx]) }}"><i class="bi bi-printer"></i></a>
                            @if ($rx->isFinal() && $pharmacyOn && auth()->user()->can('pharmacy.view'))<a class="btn btn-sm btn-outline-primary" href="{{ route('pharmacy.show', $rx) }}"><i class="bi bi-capsule-pill me-1"></i>{{ __('Pharmacy') }}</a>@endif
                            @if ($canPrescribe && $mayModify($rx))
                                @if ($rx->isDraft())
                                    <a class="btn btn-sm btn-light" title="{{ __('Edit the draft') }}" href="{{ route('records.prescriptions.edit', [$patient, $rx]) }}"><i class="bi bi-pencil"></i></a>
                                    <form method="POST" action="{{ route('records.prescriptions.finalize', [$patient, $rx]) }}" class="d-inline">@csrf<button class="btn btn-sm btn-success" title="{{ __('Finalize') }}"><i class="bi bi-check2-circle me-1"></i>{{ __('Finalize') }}</button></form>
                                    <button class="btn btn-sm btn-light text-danger js-action" title="{{ __('Discard the draft') }}" data-url="{{ route('records.prescriptions.destroy', [$patient, $rx]) }}" data-method="DELETE" data-title="{{ __('Discard this draft?') }}" data-text="{{ __('The draft is removed and the removal is kept in the audit log.') }}" data-confirm="{{ __('Yes, discard') }}"><i class="bi bi-trash"></i></button>
                                @elseif ($rx->isFinal() && ! $rx->dispensings()->exists())
                                    <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#correct-{{ $rx->id }}"><i class="bi bi-pencil-square me-1"></i>{{ __('Correct') }}</button>
                                @endif
                            @endif
                        </div>
                    </div>
                    @if ($canPrescribe && $mayModify($rx) && $rx->isFinal())
                        <form method="POST" action="{{ route('records.prescriptions.correct', [$patient, $rx]) }}" class="collapse mt-2" id="correct-{{ $rx->id }}">@csrf
                            <div class="alert alert-light border small mb-2">{{ __('A final prescription is never edited. This starts a corrected version (a new draft). The original stays on record and is marked superseded when the corrected version is finalized.') }}</div>
                            <div class="input-group input-group-sm"><input name="reason" class="form-control" maxlength="255" minlength="5" required placeholder="{{ __('What is being corrected, and why?') }}" aria-label="{{ __('Reason for the correction') }}"><button class="btn btn-primary">{{ __('Start correction') }}</button></div>
                        </form>
                    @endif
                    <div class="table-responsive mt-2"><table class="table table-sm mb-1">
                        <thead><tr><th>{{ __('Medicine') }}</th><th>{{ __('Route') }}</th><th>{{ __('Dose') }}</th><th>{{ __('Frequency') }}</th><th>{{ __('Duration') }}</th><th>{{ __('Qty') }}</th><th>{{ __('Instructions') }}</th></tr></thead>
                        <tbody>@foreach ($rx->items as $i)
                            <tr><td class="fw-semibold">{{ $i->drug }}</td><td class="small">{{ $i->route ? __(config('prescribing.routes.'.$i->route, $i->route)) : '' }}</td><td>{{ $i->dosage }}</td>
                                <td>{{ $i->frequency }}@if ($i->timing)<div class="small text-muted">{{ __(config('prescribing.timings.'.$i->timing, $i->timing)) }}</div>@endif</td><td>{{ $i->duration }}</td>
                                <td class="small">@if ($i->quantity !== null){{ rtrim(rtrim(number_format($i->quantity, 2, '.', ''), '0'), '.') }} {{ $i->quantity_unit ? __(config('prescribing.units.'.$i->quantity_unit, $i->quantity_unit)) : '' }}@endif</td><td>{{ $i->instructions }}</td></tr>
                        @endforeach</tbody>
                    </table></div>
                    @if ($rx->advice)<div class="small records-text"><strong>{{ __('Advice:') }}</strong> {{ $rx->advice }}</div>@endif
                </div>
            @empty
                @include('partials.empty', ['icon' => 'bi-prescription2', 'text' => __('No prescriptions yet.')])
            @endforelse
        </div>
        @endif

        {{-- ───────── Documents ───────── --}}
        @if ($canDocuments)
        <div class="tab-pane fade @if ($tab === 'documents') show active @endif" id="rec-documents" role="tabpanel">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 mb-0">{{ __('Reports, X-rays and papers') }} <span class="text-muted fw-normal small">{{ __('(PDF, JPG, PNG or WebP, up to :v1 MB; kept private)', ['v1' => round(config('records.max_upload_kb') / 1024)]) }}</span></h2>
                <button class="btn btn-sm btn-primary" data-records-open="docModal" data-action="{{ route('records.documents.store', $patient) }}" data-method="POST" data-title="{{ __('Attach a document') }}" data-values="{{ json_encode(['document_date' => today()->toDateString()]) }}"><i class="bi bi-paperclip me-1"></i>{{ __('Attach document') }}</button>
            </div>
            @if ($documents->isEmpty())
                @include('partials.empty', ['icon' => 'bi-folder2-open', 'text' => __('No documents attached.')])
            @else
                <div class="table-responsive"><table class="table table-sm align-middle">
                    <thead><tr><th>{{ __('Title') }}</th><th>{{ __('Type') }}</th><th>{{ __('Date') }}</th><th>{{ __('Size') }}</th><th>{{ __('Added by') }}</th><th></th></tr></thead>
                    <tbody>@foreach ($documents as $d)
                        <tr>
                            <td class="fw-semibold">{{ $d->title }}<div class="small text-muted fw-normal">{{ $d->original_name }}@if ($d->visit) {{ __('· visit of :v1', ['v1' => format_date($d->visit->visit_date)]) }}@endif</div>@if ($d->notes)<div class="small records-text fw-normal">{{ $d->notes }}</div>@endif</td>
                            <td><span class="badge {{ $d->category->badge() }}">{{ $d->category->label() }}</span></td>
                            <td>{{ $d->document_date ? format_date($d->document_date) : format_date($d->created_at) }}</td>
                            <td>{{ $d->size_label }}</td>
                            <td>{{ $d->creator?->name ?? '—' }}</td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-light" target="_blank" rel="noopener" title="{{ __('Open') }}" href="{{ route('records.documents.show', [$patient, $d]) }}"><i class="bi bi-eye"></i></a>
                                <a class="btn btn-sm btn-light" title="{{ __('Download') }}" href="{{ route('records.documents.show', [$patient, $d, 'download' => 1]) }}"><i class="bi bi-download"></i></a>
                                @if ($mayModify($d))
                                    <button class="btn btn-sm btn-light text-danger js-action" title="{{ __('Remove') }}" data-url="{{ route('records.documents.destroy', [$patient, $d]) }}" data-method="DELETE" data-title="Remove {{ e($d->title) }}?" data-text="It disappears from the list; the file itself is kept for the clinic's records." data-confirm="Yes, remove"><i class="bi bi-trash"></i></button>
                                @endif
                            </td>
                        </tr>
                    @endforeach</tbody>
                </table></div>
            @endif
        </div>
        @endif

        {{-- ───────── Timeline ───────── --}}
        @if ($canRecords)
        @if ($canRecords && ! empty($trends))
        <div class="tab-pane fade @if ($tab === 'trends') show active @endif" id="rec-trends" role="tabpanel">
            @include('records.partials.trends', ['trends' => $trends])
        </div>
        @endif

        <div class="tab-pane fade @if ($tab === 'timeline') show active @endif" id="rec-timeline" role="tabpanel">
            @if ($timeline->isEmpty())
                @include('partials.empty', ['icon' => 'bi-clock-history', 'text' => __('Nothing has happened for this patient yet.')])
            @else
                <ul class="timeline">
                    @php $prev = null; @endphp
                    @foreach ($timeline as $e)
                        @php $day = $e['date']->isToday() ? 'Today' : ($e['date']->isYesterday() ? 'Yesterday' : $e['date']->translatedFormat('d M Y')); @endphp
                        @if ($day !== $prev)<li class="tl-day">{{ $day }}</li>@php $prev = $day; @endphp @endif
                        <li class="tl-item">
                            <span class="tl-dot t-{{ $e['tone'] }}"><i class="bi {{ $e['icon'] }}"></i></span>
                            <div class="tl-body">
                                <div class="d-flex justify-content-between gap-3 align-items-start">
                                    <div class="min-w-0">
                                        @if ($e['url'])<a href="{{ $e['url'] }}" class="tl-title">{{ $e['title'] }}</a>@else<span class="tl-title">{{ $e['title'] }}</span>@endif
                                        @if ($e['badge'])<span class="badge {{ $e['badge']['class'] }} ms-1">{{ $e['badge']['label'] }}</span>@endif
                                        @if ($e['detail'])<div class="text-muted small">{{ $e['detail'] }}</div>@endif
                                    </div>
                                    @if ($e['amount'] !== null)<span class="tl-amt {{ $e['type'] === 'payment' ? 'text-success' : '' }}">{{ $e['type'] === 'payment' ? '+ ' : '' }}{{ money($e['amount']) }}</span>@endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
        @endif
    </div>
</div>

@include('records.partials.modals')
@endsection

@push('scripts')
@php
    $recordsOld = old('_modal')
        ? ['modal' => old('_modal'), 'action' => old('_action'), 'method' => old('_method', 'POST'), 'values' => collect(old())->except(['_token', '_method', '_modal', '_action', 'file'])->all()]
        : null;
@endphp
<script>window.recordsOld = {!! json_encode($recordsOld, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};</script>
@endpush
