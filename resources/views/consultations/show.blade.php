@extends('layouts.app')
@section('title', $template->title())
@section('subtitle', $visit->patient->name.' · '.format_date($visit->visit_date))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('visits.index') }}">{{ __('Visits') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('visits.show', $visit) }}">{{ format_date($visit->visit_date) }}</a></li>
    <li class="breadcrumb-item active">{{ $template->title() }}</li>
@endsection
@section('actions')
    @if ($consultation->exists)
        <a href="{{ route('consultations.print', [$visit, $template->specialty->value]) }}" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="bi bi-printer me-1"></i>{{ __('Print') }}</a>
        <a href="{{ route('consultations.pdf', [$visit, $template->specialty->value]) }}" class="btn btn-outline-primary"><i class="bi bi-filetype-pdf me-1"></i>{{ __('PDF') }}</a>
        @if ($template->extra('spectacle'))
            <a href="{{ route('consultations.spectacle', [$visit, $template->specialty->value]) }}" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="bi bi-eyeglasses me-1"></i>{{ __('Spectacle prescription') }}</a>
        @endif
    @endif
    <a href="{{ route('visits.show', $visit) }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>{{ __('Back to visit') }}</a>
@endsection

@php
    $values = $consultation->data ?? [];
    $specialtyKey = $template->specialty->value;
    $patient = $visit->patient;
@endphp

@section('content')
@include('partials.allergy-banner', ['patient' => $patient])
<div class="row g-3 consultation-page">
    <div class="col-xl-9">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <span class="badge consultation-level">{{ __($template->level()) }}</span>
            @if ($consultation->exists)
                <span class="badge {{ $consultation->status->badge() }}">{{ $consultation->status->label() }}</span>
                @if ($consultation->isFinal())
                    <span class="small text-muted">{{ __('Finalized by :v1 on :v2', ['v1' => $consultation->finalizer?->name ?? '—', 'v2' => format_date($consultation->finalized_at)]) }}</span>
                @endif
            @else
                <span class="badge bg-secondary">{{ __('Not started') }}</span>
            @endif
            @if ($consultation->exists && $consultation->template_version !== $template->version())
                <span class="small text-muted">{{ __('Written with template version :v1; this clinic now uses version :v2.', ['v1' => $consultation->template_version, 'v2' => $template->version()]) }}</span>
            @endif
        </div>

        @error('consultation')<div class="alert alert-danger">{{ $message }}</div>@enderror
        @if ($errors->any() && $editable)
            <div class="alert alert-danger py-2 small"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('Some values need attention. They are marked below; nothing was saved.') }}</div>
        @endif

        @if ($editable)
            <form method="POST" action="{{ route('consultations.save', [$visit, $specialtyKey]) }}" id="consultationForm" data-cons-form novalidate>
                @csrf
                @if ($carry)
                    <div class="alert alert-light border d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
                        <span class="small"><i class="bi bi-clock-history me-1"></i>{{ __('This patient was seen on :v1.', ['v1' => format_date($carry['date'])]) }} {{ __('Fill the empty written fields from that visit?') }}</span>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-cons-carry='@json($carry['values'])'><i class="bi bi-files me-1"></i>{{ __('Copy from the previous visit') }}</button>
                    </div>
                @endif
                @foreach ($template->sections() as $section)
                    <div class="card mb-3 consultation-section">
                        <div class="card-header">{{ __($section['title']) }}</div>
                        <div class="card-body">
                            <div class="row g-3">
                                @foreach ($section['fields'] as $item)
                                    @if (! empty($item['paired']))
                                        <div class="col-12 consultation-pair">
                                            <div class="row g-2 align-items-end">
                                                <div class="col-12 col-md-3"><span class="form-label mb-1 d-block fw-semibold">{{ __($item['label']) }}@if ($item['unit']) <span class="text-muted fw-normal">({{ $item['unit'] }})</span>@endif</span></div>
                                                @foreach ($item['cells'] as $cell)
                                                    <div class="col-6 col-md-4">
                                                        @include('consultations._field', ['field' => $cell, 'name' => 'data['.$cell['key'].']', 'id' => 'f-'.$cell['key'], 'label' => $cell['side'],
                                                            'value' => old('data.'.$cell['key'], $values[$cell['key']] ?? ''), 'error' => $errors->first('data.'.$cell['key'])])
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @elseif (($item['type'] ?? '') === 'rows')
                                        @php
                                            $rowKey = $item['key'];
                                            $rowValues = old('data.'.$rowKey, $values[$rowKey] ?? []);
                                            $rowValues = is_array($rowValues) && $rowValues !== [] ? array_values($rowValues) : [[]];
                                            $rowError = $errors->first('data.'.$rowKey);
                                        @endphp
                                        <div class="col-12 consultation-rows" data-cons-rows data-next="{{ count($rowValues) }}" data-max="{{ $item['max_rows'] ?? 30 }}">
                                            <div class="fw-semibold mb-1">{{ __($item['label']) }}@if (! empty($item['required'])) <span class="text-danger">*</span>@endif</div>
                                            @if (! empty($item['help']))<div class="form-text mt-0 mb-2">{{ __($item['help']) }}</div>@endif
                                            @if ($rowError)<div class="text-danger small mb-1">{{ $rowError }}</div>@endif
                                            <div class="consultation-rows-list" data-cons-rows-list>
                                                @foreach ($rowValues as $i => $row)
                                                    @include('consultations._row', ['item' => $item, 'index' => $i, 'row' => $row])
                                                @endforeach
                                            </div>
                                            <template data-cons-row-template>@include('consultations._row', ['item' => $item, 'index' => '__INDEX__', 'row' => []])</template>
                                            <button type="button" class="btn btn-sm btn-outline-primary mt-1" data-cons-add-row><i class="bi bi-plus-lg me-1"></i>{{ __('Add line') }}</button>
                                        </div>
                                    @else
                                        @php
                                            $default = ($item['default'] ?? null) === 'today' ? today()->toDateString() : ($item['default'] ?? '');
                                            $wide = ($item['type'] ?? 'text') === 'textarea' || ($section['columns'] ?? 2) == 1;
                                            $col = $wide ? 'col-12' : (($section['columns'] ?? 2) >= 4 ? 'col-6 col-md-3' : 'col-12 col-md-6');
                                        @endphp
                                        <div class="{{ $col }}">
                                            @include('consultations._field', ['field' => $item, 'name' => 'data['.$item['key'].']', 'id' => 'f-'.$item['key'],
                                                'value' => old('data.'.$item['key'], $values[$item['key']] ?? $default), 'error' => $errors->first('data.'.$item['key'])])
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    </div>
                    {{-- The diagnoses card sits right under the section that holds the Diagnosis field. --}}
                    @if (collect($section['fields'])->contains(fn ($f) => ($f['key'] ?? '') === 'diagnosis'))
                        @include('consultations._diagnoses-form', ['consultation' => $consultation])
                    @endif
                @endforeach

                <div class="sticky-foot">
                    <div class="small text-muted"><i class="bi bi-keyboard me-1"></i>{{ __('Enter moves to the next field · Ctrl+S saves the draft') }} <span class="ms-2" data-cons-autosave-status aria-live="polite"></span></div>
                    <div class="d-flex gap-2">
                        <button type="submit" name="action" value="draft" class="btn btn-outline-primary" data-cons-draft><i class="bi bi-save me-1"></i>{{ __('Save draft') }}</button>
                        <button type="submit" name="action" value="final" class="btn btn-primary" data-cons-final data-confirm-text="{{ __('A final consultation is locked. You can reopen it later if something needs correcting.') }}"><i class="bi bi-check2-circle me-1"></i>{{ __('Finalize') }}</button>
                    </div>
                </div>
            </form>
        @else
            @if (! $canManage && $consultation->exists && ! $consultation->isFinal())
                <div class="alert alert-info py-2 small">{{ __('This consultation is still a draft. You can read it but not change it.') }}</div>
            @endif
            @include('consultations._values', ['template' => $template, 'consultation' => $consultation])
            @include('consultations._diagnoses-values', ['consultation' => $consultation])
            @if ($consultation->isFinal() && $canReopen)
                <form method="POST" action="{{ route('consultations.reopen', [$visit, $specialtyKey]) }}" class="mt-3" data-cons-reopen>
                    @csrf
                    <button type="submit" class="btn btn-outline-warning"><i class="bi bi-unlock me-1"></i>{{ __('Reopen as draft') }}</button>
                </form>
            @endif
        @endif
    </div>

    <div class="col-xl-3">
        <div class="card mb-3">
            <div class="card-header">{{ __('Patient') }}</div>
            <div class="card-body small">
                <div class="fw-semibold"><a href="{{ route('patients.show', $patient->id) }}">{{ $patient->name }}</a></div>
                <div class="text-muted">{{ $patient->uhid }}@if ($patient->ageText()) · {{ $patient->ageText() }}@endif · {{ $patient->gender->label() }}</div>
                <div class="mt-1">{{ __('Doctor') }}: {{ $visit->doctor->name }}</div>
                @if ($patient->blood_group)<div class="mt-1">{{ __('Blood group') }}: <strong>{{ $patient->blood_group->value }}</strong></div>@endif
            </div>
        </div>

        @if ($context['records']['clinical'])
            <div class="card mb-3">
                <div class="card-header">{{ __('Medical background') }}</div>
                <div class="card-body small">
                    <div class="fw-semibold">{{ __('Active conditions') }}</div>
                    @forelse ($context['records']['conditions'] as $c)<span class="badge text-bg-light border me-1 mb-1">{{ $c->name }}</span>@empty<div class="text-muted">{{ __('None recorded.') }}</div>@endforelse
                    <div class="fw-semibold mt-2">{{ __('Current medicines') }}</div>
                    @forelse ($context['records']['medications'] as $m)<div>{{ $m->name }}@if ($m->dosage) <span class="text-muted">· {{ $m->dosage }}</span>@endif</div>@empty<div class="text-muted">{{ __('None recorded.') }}</div>@endforelse
                    <a href="{{ route('records.index', ['patient' => $patient]) }}" class="small d-inline-block mt-2">{{ __('Open full medical record') }}</a>
                </div>
            </div>
        @endif

        @if ($context['previous'])
            @php $prev = $context['previous']; @endphp
            <div class="card mb-3">
                <div class="card-header">{{ __('Previous consultation') }}</div>
                <div class="card-body small">
                    <div class="text-muted">{{ format_date($prev['date']) }}@if ($prev['doctor']) · {{ $prev['doctor'] }}@endif @unless ($prev['final']) · {{ __('draft') }}@endunless</div>
                    @foreach ($prev['diagnoses'] as $dx)<div class="fw-semibold">{{ $dx }}</div>@endforeach
                    @if ($prev['vitals'])
                        <div class="mt-2 text-muted">{{ __('Vitals then') }}: @foreach ($prev['vitals'] as $label => $v){{ __($label) }} {{ $v }}@if (! $loop->last), @endif @endforeach</div>
                    @endif
                    @can('view', $visit)<a href="{{ route('visits.show', $prev['visit_id']) }}" class="small d-inline-block mt-1">{{ __('Open that visit') }}</a>@endcan
                </div>
            </div>
        @endif

        @if ($template->showsPrescriptions())
            <div class="card mb-3">
                <div class="card-header">{{ __('Prescriptions for this visit') }}</div>
                <div class="card-body small">
                    @forelse ($prescriptions as $rx)
                        <div class="d-flex justify-content-between align-items-center py-1">
                            <span>{{ format_date($rx->prescribed_on) }} · {{ $rx->items_count }} {{ $rx->items_count === 1 ? __('medicine') : __('medicines') }} <span class="badge {{ $rx->isDraft() ? 'bg-warning text-dark' : ($rx->isSuperseded() ? 'bg-secondary' : 'bg-success') }}">{{ $rx->statusLabel() }}@if ($rx->version > 1) v{{ $rx->version }}@endif</span></span>
                            @can('viewRecords', $patient)<a href="{{ route('records.prescriptions.print', [$patient, $rx]) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="{{ __('Print') }}"><i class="bi bi-printer"></i></a>@endcan
                        </div>
                    @empty
                        <div class="text-muted">{{ __('No prescription written for this visit yet.') }}</div>
                    @endforelse
                    @can('managePrescriptions', $patient)
                        <a href="{{ route('records.prescriptions.create', ['patient' => $patient, 'visit' => $visit->id, 'return' => route('consultations.show', [$visit, $specialtyKey], false)]) }}" class="btn btn-sm btn-outline-primary mt-2"><i class="bi bi-prescription2 me-1"></i>{{ __('Write a prescription') }}</a>
                        <div class="form-text">{{ __('Opens the prescription form for this visit and returns here. Prescriptions are kept in the patient’s medical records.') }}</div>
                    @endcan
                </div>
            </div>
        @endif

        @if ($template->extra('documents'))
            @can('viewDocuments', $patient)
                <div class="card mb-3">
                    <div class="card-header">{{ __('Photos and documents') }}</div>
                    <div class="card-body small">
                        <div class="text-muted mb-2">{{ __('Clinical photographs are kept with the patient’s documents.') }}</div>
                        <a href="{{ route('records.index', ['patient' => $patient, 'tab' => 'documents']) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-camera me-1"></i>{{ __('Open documents') }}</a>
                    </div>
                </div>
            @endcan
        @endif

        @if ($specialtyKey === 'physiotherapy')
            <div class="card mb-3">
                <div class="card-header">{{ __('Therapy plans') }}</div>
                <div class="card-body small">
                    @forelse ($plans as $plan)
                        <div class="d-flex justify-content-between align-items-center py-1">
                            <a href="{{ route('therapy.plans.show', [$patient, $plan]) }}">{{ $plan->title }}</a>
                            <span class="badge {{ $plan->status->badge() }}">{{ $plan->sessions_count }}/{{ $plan->planned_sessions }}</span>
                        </div>
                    @empty
                        <div class="text-muted">{{ __('No therapy plan yet. A plan tracks the planned sessions and the pain progress.') }}</div>
                    @endforelse
                    @if ($canManage)
                        <button type="button" class="btn btn-sm btn-outline-primary mt-2" data-bs-toggle="collapse" data-bs-target="#newPlan"><i class="bi bi-plus-lg me-1"></i>{{ __('New therapy plan') }}</button>
                        <form method="POST" action="{{ route('therapy.plans.store', $patient) }}" class="collapse mt-3 @if ($errors->hasAny(['title', 'planned_sessions', 'start_date'])) show @endif" id="newPlan">
                            @csrf
                            <input type="hidden" name="visit_id" value="{{ $visit->id }}">
                            <div class="mb-2"><label class="form-label mb-1" for="plan-title">{{ __('Title') }} <span class="text-danger">*</span></label>
                                <input type="text" id="plan-title" name="title" class="form-control form-control-sm @error('title') is-invalid @enderror" maxlength="150" required value="{{ old('title', ($template->field('body_region')['options'][$values['body_region'] ?? ''] ?? __('Physiotherapy')).' '.__('programme')) }}">
                                @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                            <div class="row g-2 mb-2">
                                <div class="col-6"><label class="form-label mb-1" for="plan-sessions">{{ __('Planned sessions') }} <span class="text-danger">*</span></label>
                                    <input type="number" id="plan-sessions" name="planned_sessions" class="form-control form-control-sm @error('planned_sessions') is-invalid @enderror" min="1" max="200" required value="{{ old('planned_sessions', 10) }}">
                                    @error('planned_sessions')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                                <div class="col-6"><label class="form-label mb-1" for="plan-start">{{ __('Start date') }} <span class="text-danger">*</span></label>
                                    <input type="date" id="plan-start" name="start_date" class="form-control form-control-sm @error('start_date') is-invalid @enderror" required value="{{ old('start_date', today()->toDateString()) }}">
                                    @error('start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                            </div>
                            <input type="hidden" name="body_region" value="{{ $values['body_region'] ?? '' }}">
                            <input type="hidden" name="diagnosis" value="{{ \Illuminate\Support\Str::limit($values['diagnosis'] ?? '', 1900, '') }}">
                            <input type="hidden" name="goals" value="{{ \Illuminate\Support\Str::limit($values['goals'] ?? '', 2900, '') }}">
                            <button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-check-lg me-1"></i>{{ __('Create plan') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
