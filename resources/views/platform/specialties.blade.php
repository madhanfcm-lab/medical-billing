@extends('layouts.app')
@section('title', __('Specialties: :name', ['name' => $organization->name]))
@section('subtitle', __('Choose which specialty modules this clinic can use. Saving confirms the choice.'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('platform.organizations.index') }}">{{ __('Customers') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('platform.organizations.edit', $organization) }}">{{ $organization->name }}</a></li>
    <li class="breadcrumb-item active">{{ __('Specialties') }}</li>
@endsection

@section('content')
@php
    $stateLabels = ['unconfigured' => [__('Not chosen yet'), 'bg-secondary'], 'pending_review' => [__('Needs review'), 'bg-warning text-dark'], 'confirmed' => [__('Confirmed'), 'bg-success']];
    [$stateLabel, $stateClass] = $stateLabels[$state];
    $currentPrimary = old('primary_specialty', $organization->primary_specialty);
    $checked = old('specialties', $enabled);
@endphp
<form method="POST" action="{{ route('platform.organizations.specialties.update', $organization) }}" class="card" style="max-width:760px" novalidate data-loading-form>
    @csrf @method('PUT')
    <div class="card-body">
        <div class="mb-3"><span class="badge {{ $stateClass }}">{{ $stateLabel }}</span>
            @if ($state !== 'confirmed')<span class="text-muted small ms-2">{{ __('Until confirmed, Dental stays available to this clinic.') }}</span>@endif</div>
        @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $m)<div>{{ $m }}</div>@endforeach</div>@endif

        <div class="table-responsive"><table class="table align-middle mb-3">
            <thead><tr><th>{{ __('Enabled') }}</th><th>{{ __('Specialty') }}</th><th>{{ __('What is built') }}</th><th class="text-center">{{ __('Main') }}</th></tr></thead>
            <tbody>
            @foreach (\App\Enums\Specialty::cases() as $s)
                <tr>
                    <td><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="specialties[]" value="{{ $s->value }}" id="sp-{{ $s->value }}" @checked(in_array($s->value, (array) $checked, true))><label class="visually-hidden" for="sp-{{ $s->value }}">{{ $s->label() }}</label></div></td>
                    <td class="fw-semibold">{{ $s->label() }}@if ($s === \App\Enums\Specialty::Dental && $dentalRecords > 0)<div class="small text-muted fw-normal">{{ __(':n dental records exist, so it cannot be switched off.', ['n' => number_format($dentalRecords)]) }}</div>@endif</td>
                    <td class="text-muted small">{{ $s->level() }}</td>
                    <td class="text-center"><input class="form-check-input" type="radio" name="primary_specialty" value="{{ $s->value }}" aria-label="{{ __('Main specialty: :v1', ['v1' => $s->label()]) }}" @checked($currentPrimary === $s->value)></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="form-text">{{ __('"Basic template" specialties get the shared consultation form plus presets; they are not full modules.') }}</div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ route('platform.organizations.edit', $organization) }}" class="btn btn-light">{{ __('Back') }}</a>
        <button class="btn btn-primary">{{ __('Save specialties') }}</button>
    </div>
</form>
<div class="card mt-4" style="max-width:760px">
    <div class="card-body">
        <h2 class="h6 mb-1">{{ __('Starter data') }}</h2>
        <p class="text-muted small mb-3">{{ __('Adds the specialty\'s starting departments, services with starter fees, and inventory and expense categories to this clinic. It only adds what is missing and never deletes or changes anything. The clinic can edit the fees afterwards.') }}</p>
        <form method="POST" action="{{ route('platform.organizations.specialties.apply-preset', $organization) }}" class="row g-2 align-items-end" data-loading-form>
            @csrf
            <div class="col-sm-6">
                <label class="form-label" for="preset-specialty">{{ __('Specialty') }}</label>
                <select class="form-select" name="specialty" id="preset-specialty" required>
                    @foreach (\App\Enums\Specialty::cases() as $s)
                        @if (config()->has('specialty_presets.'.$s->value))
                            <option value="{{ $s->value }}" @selected($organization->primary_specialty === $s->value)>{{ $s->label() }}@if (in_array($s->value, $appliedPresets, true)) ({{ __('already applied') }})@endif</option>
                        @endif
                    @endforeach
                </select>
            </div>
            <div class="col-sm-auto"><button class="btn btn-outline-primary" onclick="return confirm('{{ __('Add this specialty\'s starter data to :name?', ['name' => addslashes($organization->name)]) }}')">{{ __('Apply starter data') }}</button></div>
        </form>
    </div>
</div>
@endsection
