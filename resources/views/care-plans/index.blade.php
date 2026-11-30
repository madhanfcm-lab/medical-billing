@extends('layouts.app')
@section('title', __('Care plans'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('patients.show', $patient) }}">{{ $patient->name }}</a></li><li class="breadcrumb-item active">{{ __('Care plans') }}</li>@endsection
@section('actions')
    @can('manageCarePlans', $patient)<a class="btn btn-primary" href="{{ route('care-plans.create', $patient) }}"><i class="bi bi-plus-lg me-1"></i>{{ __('New plan') }}</a>@endcan
@endsection

@section('content')
@include('partials.allergy-banner', ['patient' => $patient])
<div class="card mb-3"><div class="card-body"><strong>{{ $patient->name }}</strong> <span class="text-muted">{{ $patient->uhid }}</span>
    <div class="small text-muted">{{ __('A care plan lists the procedures a patient will have, with an estimate. Billing is a separate step.') }}</div></div></div>

@forelse ($plans as $plan)
    @php $t = $service->totals($plan); @endphp
    <a href="{{ route('care-plans.show', [$patient, $plan]) }}" class="card mb-2 text-decoration-none text-reset">
        <div class="card-body d-flex flex-wrap justify-content-between gap-2 align-items-center">
            <div>
                <strong>{{ $plan->title }}</strong> <span class="badge {{ $plan->status->badge() }} ms-1">{{ $plan->status->label() }}</span>
                <div class="small text-muted">{{ format_date($plan->created_at) }} · {{ $plan->doctor->name }}@if ($plan->specialty) · {{ \App\Enums\Specialty::tryFrom($plan->specialty)?->label() }}@endif</div>
            </div>
            <div class="text-end">
                <div>{{ __('Estimate') }} <strong>{{ money($t['estimate']) }}</strong></div>
                <div class="small text-muted">{{ __('Billed :v1', ['v1' => money($t['billed'])]) }}</div>
            </div>
        </div>
    </a>
@empty
    <div class="card"><div class="card-body">@include('partials.empty', ['icon' => 'bi-card-checklist', 'text' => __('No care plans for this patient yet.')])</div></div>
@endforelse
@endsection
