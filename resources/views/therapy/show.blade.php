@extends('layouts.app')
@section('title', $plan->title)
@section('subtitle', $patient->name.' · '.$patient->uhid)
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('therapy.plans.index') }}">{{ __('Therapy plans') }}</a></li>
    <li class="breadcrumb-item active">{{ $plan->title }}</li>
@endsection
@section('actions')
    @if ($canManage)
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#planModal"><i class="bi bi-pencil me-1"></i>{{ __('Edit plan') }}</button>
        @if ($plan->status === \App\Enums\TherapyPlanStatus::Active)
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#sessionModal" data-therapy-new><i class="bi bi-plus-lg me-1"></i>{{ __('Log session') }}</button>
        @endif
    @endif
@endsection

@section('content')
@php
    $editSession = null;
    $isOpen = $plan->status === \App\Enums\TherapyPlanStatus::Active;
    $sessionErrors = $errors->hasAny(['session_date', 'pain_before', 'pain_after', 'modalities', 'modalities.*', 'exercises', 'notes']);
@endphp
<div class="row g-3 therapy-page">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center"><span>{{ __('Pain progress') }}</span>
                <span class="small text-muted">{{ __('0 = no pain, 10 = worst pain') }}</span></div>
            <div class="card-body">
                @if ($progress['done'] === 0)
                    @include('partials.empty', ['icon' => 'bi-graph-down', 'text' => __('The chart appears after the first session is logged.')])
                @else
                    <div class="therapy-chart-wrap"><canvas id="therapyChart" data-therapy-chart="{{ json_encode($progress['points']) }}" role="img" aria-label="{{ __('Pain before and after each session') }}"></canvas></div>
                    <div class="row text-center g-2 mt-2">
                        <div class="col-4"><div class="text-muted small">{{ __('First session pain') }}</div><div class="fs-5 fw-semibold">{{ $progress['first_before'] }}</div></div>
                        <div class="col-4"><div class="text-muted small">{{ __('Latest pain after') }}</div><div class="fs-5 fw-semibold">{{ $progress['last_after'] }}</div></div>
                        <div class="col-4"><div class="text-muted small">{{ __('Overall change') }}</div><div class="fs-5 fw-semibold {{ $progress['change'] > 0 ? 'text-success' : ($progress['change'] < 0 ? 'text-danger' : '') }}">{{ $progress['change'] > 0 ? '−' : ($progress['change'] < 0 ? '+' : '') }}{{ abs($progress['change']) }}</div></div>
                    </div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header">{{ __('Sessions') }}</div>
            <div class="card-body p-0">
                @if ($plan->sessions->isEmpty())
                    @include('partials.empty', ['icon' => 'bi-activity', 'text' => __('No session has been logged yet.')])
                @else
                    <div class="table-responsive"><table class="table align-middle mb-0">
                        <thead><tr><th>#</th><th>{{ __('Date') }}</th><th>{{ __('Pain before → after') }}</th><th>{{ __('Modalities') }}</th><th>{{ __('Exercises and notes') }}</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($plan->sessions as $s)
                            @php $sv = ['session_date' => $s->session_date->toDateString(), 'pain_before' => $s->pain_before, 'pain_after' => $s->pain_after, 'modalities' => $s->modalities ?? [], 'exercises' => $s->exercises, 'notes' => $s->notes, 'visit_id' => $s->visit_id]; @endphp
                            <tr>
                                <td>{{ $s->session_no }}</td>
                                <td>{{ format_date($s->session_date) }}<div class="small text-muted">{{ $s->doctor?->name }}</div></td>
                                <td>{{ $s->pain_before }} → {{ $s->pain_after }}</td>
                                <td>{{ implode(', ', $s->modalities ?? []) ?: '—' }}</td>
                                <td class="therapy-text">{{ $s->exercises }}@if ($s->exercises && $s->notes)<br>@endif<span class="text-muted">{{ $s->notes }}</span></td>
                                <td class="text-end">@if ($canManage)<button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#sessionModal"
                                    data-therapy-edit data-action="{{ route('therapy.sessions.update', [$patient, $plan, $s]) }}"
                                    data-values="{{ json_encode($sv) }}" title="{{ __('Edit') }}"><i class="bi bi-pencil"></i></button>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center"><span>{{ __('Plan') }}</span><span class="badge {{ $plan->status->badge() }}">{{ $plan->status->label() }}</span></div>
            <div class="card-body small">
                <div class="progress mb-2" style="height:8px" role="progressbar" aria-valuenow="{{ $progress['done'] }}" aria-valuemin="0" aria-valuemax="{{ $plan->planned_sessions }}"><div class="progress-bar" style="width: {{ min(100, round($progress['done'] / max(1, $plan->planned_sessions) * 100)) }}%"></div></div>
                <div class="mb-2"><strong>{{ $progress['done'] }}</strong> {{ __('of :v1 planned sessions done', ['v1' => $plan->planned_sessions]) }}</div>
                <dl class="row mb-0 detail-list">
                    <dt class="col-5">{{ __('Started') }}</dt><dd class="col-7">{{ format_date($plan->start_date) }}</dd>
                    <dt class="col-5">{{ __('Doctor') }}</dt><dd class="col-7">{{ $plan->doctor?->name ?? '—' }}</dd>
                    @if ($plan->body_region)<dt class="col-5">{{ __('Region') }}</dt><dd class="col-7">{{ \Illuminate\Support\Str::headline($plan->body_region) }}</dd>@endif
                    @if ($plan->visit)<dt class="col-5">{{ __('Visit') }}</dt><dd class="col-7"><a href="{{ route('visits.show', $plan->visit_id) }}">{{ format_date($plan->visit->visit_date) }}</a></dd>@endif
                    @if ($progress['relief_average'] !== null)<dt class="col-5">{{ __('Average relief per session') }}</dt><dd class="col-7">{{ $progress['relief_average'] }}</dd>@endif
                </dl>
                @if ($plan->diagnosis)<div class="mt-2"><div class="text-muted">{{ __('Diagnosis') }}</div><div class="therapy-text">{{ $plan->diagnosis }}</div></div>@endif
                @if ($plan->goals)<div class="mt-2"><div class="text-muted">{{ __('Goals') }}</div><div class="therapy-text">{{ $plan->goals }}</div></div>@endif
                @if ($canManage)
                    <hr>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach ($statuses as $st)
                            @if ($st !== $plan->status)
                                <form method="POST" action="{{ route('therapy.plans.status', [$patient, $plan]) }}">@csrf<input type="hidden" name="status" value="{{ $st->value }}">
                                    <button class="btn btn-sm btn-outline-secondary" type="submit">{{ $st === \App\Enums\TherapyPlanStatus::Active ? __('Reactivate') : ($st === \App\Enums\TherapyPlanStatus::Completed ? __('Mark completed') : __('Cancel plan')) }}</button></form>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

@if ($canManage)
{{-- edit plan --}}
<div class="modal fade" id="planModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="POST" action="{{ route('therapy.plans.update', [$patient, $plan]) }}" class="modal-content">
    @csrf @method('PUT')
    <div class="modal-header"><h5 class="modal-title">{{ __('Edit therapy plan') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label" for="pl-title">{{ __('Title') }} <span class="text-danger">*</span></label><input id="pl-title" name="title" class="form-control @error('title') is-invalid @enderror" maxlength="150" required value="{{ old('title', $plan->title) }}">@error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-6"><label class="form-label" for="pl-n">{{ __('Planned sessions') }} <span class="text-danger">*</span></label><input id="pl-n" type="number" name="planned_sessions" min="1" max="200" required class="form-control @error('planned_sessions') is-invalid @enderror" value="{{ old('planned_sessions', $plan->planned_sessions) }}">@error('planned_sessions')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-6"><label class="form-label" for="pl-d">{{ __('Start date') }} <span class="text-danger">*</span></label><input id="pl-d" type="date" name="start_date" required class="form-control @error('start_date') is-invalid @enderror" value="{{ old('start_date', $plan->start_date->toDateString()) }}">@error('start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-12"><label class="form-label" for="pl-dx">{{ __('Diagnosis') }}</label><textarea id="pl-dx" name="diagnosis" rows="2" maxlength="2000" class="form-control">{{ old('diagnosis', $plan->diagnosis) }}</textarea></div>
        <div class="col-12"><label class="form-label" for="pl-g">{{ __('Goals') }}</label><textarea id="pl-g" name="goals" rows="2" maxlength="3000" class="form-control">{{ old('goals', $plan->goals) }}</textarea></div>
        <input type="hidden" name="body_region" value="{{ $plan->body_region }}">
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-primary" type="submit">{{ __('Save') }}</button></div>
</form></div></div>

{{-- log / edit session --}}
<div class="modal fade @if ($sessionErrors) therapy-reopen @endif" id="sessionModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg">
    <form method="POST" action="{{ route('therapy.sessions.store', [$patient, $plan]) }}" class="modal-content" data-therapy-form data-store-action="{{ route('therapy.sessions.store', [$patient, $plan]) }}">
    @csrf <input type="hidden" name="_method" value="POST" data-therapy-method>
    <div class="modal-header"><h5 class="modal-title" data-therapy-title>{{ __('Log session') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
    <div class="modal-body row g-3">
        @foreach (['session_date', 'pain_before', 'pain_after'] as $f)@error($f)<div class="col-12"><div class="alert alert-danger py-1 mb-0 small">{{ $message }}</div></div>@enderror @endforeach
        <div class="col-md-4"><label class="form-label" for="se-date">{{ __('Date') }} <span class="text-danger">*</span></label><input id="se-date" type="date" name="session_date" required max="{{ today()->toDateString() }}" class="form-control" value="{{ old('session_date', today()->toDateString()) }}"></div>
        <div class="col-6 col-md-4"><label class="form-label" for="se-pb">{{ __('Pain before') }} <span class="text-danger">*</span></label><div class="input-group"><input id="se-pb" type="number" name="pain_before" min="0" max="10" step="1" required class="form-control" value="{{ old('pain_before') }}"><span class="input-group-text">0-10</span></div></div>
        <div class="col-6 col-md-4"><label class="form-label" for="se-pa">{{ __('Pain after') }} <span class="text-danger">*</span></label><div class="input-group"><input id="se-pa" type="number" name="pain_after" min="0" max="10" step="1" required class="form-control" value="{{ old('pain_after') }}"><span class="input-group-text">0-10</span></div></div>
        <div class="col-12"><div class="form-label">{{ __('Modalities') }}</div>
            <div class="d-flex flex-wrap gap-2">@foreach ($modalities as $m)<div class="form-check form-check-inline m-0"><input class="form-check-input" type="checkbox" name="modalities[]" value="{{ $m }}" id="mod-{{ $loop->index }}" @checked(in_array($m, (array) old('modalities', [])))><label class="form-check-label" for="mod-{{ $loop->index }}">{{ $m }}</label></div>@endforeach</div></div>
        <div class="col-12"><label class="form-label" for="se-ex">{{ __('Exercises given') }}</label><textarea id="se-ex" name="exercises" rows="3" maxlength="3000" class="form-control">{{ old('exercises') }}</textarea></div>
        <div class="col-12"><label class="form-label" for="se-notes">{{ __('Notes') }}</label><textarea id="se-notes" name="notes" rows="2" maxlength="3000" class="form-control">{{ old('notes') }}</textarea></div>
        <div class="col-md-6"><label class="form-label" for="se-visit">{{ __('Visit (optional)') }}</label><select id="se-visit" name="visit_id" class="form-select"><option value="">{{ __('Not linked') }}</option>@foreach ($visits as $v)<option value="{{ $v->id }}">{{ format_date($v->visit_date) }}</option>@endforeach</select></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-primary" type="submit">{{ __('Save session') }}</button></div>
</form></div></div>
@endif
@endsection
