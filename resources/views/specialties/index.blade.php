@extends('layouts.app')
@section('title', __('Specialties'))
@section('subtitle', __('The specialties enabled for your clinic. Only the platform owner can change them.'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Specialties') }}</li>@endsection

@section('content')
<div class="card" style="max-width:760px"><div class="card-body">
    @if ($state === 'confirmed' && $enabled->isNotEmpty())
        <ul class="list-group list-group-flush mb-3">
            @foreach ($enabled as $s)
                <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                    <span class="fw-semibold">{{ $s->label() }} @if ($s->value === $organization->primary_specialty)<span class="badge bg-primary ms-1">{{ __('Main') }}</span>@endif</span>
                    <span class="text-muted small">{{ $s->level() }}</span>
                </li>
            @endforeach
        </ul>
    @elseif ($enabled->isNotEmpty())
        <p class="text-muted">{{ __('Your specialty has not been confirmed yet. Everything you already use stays available.') }}</p>
        <ul class="mb-3">@foreach ($enabled as $s)<li>{{ $s->label() }}</li>@endforeach</ul>
    @else
        <p class="text-muted">{{ __('No specialty has been chosen yet. Everything you already use stays available.') }}</p>
    @endif
    <p class="small text-muted mb-0">{{ __('To add or remove a specialty, contact support.') }}@if (config('clinic.support_contact')) {{ config('clinic.support_contact') }}@endif</p>
</div></div>
@endsection
