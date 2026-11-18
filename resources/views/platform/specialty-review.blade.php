@extends('layouts.app')
@section('title', __('Specialty review'))
@section('subtitle', __('These clinics were classified automatically from how they use the system. Nothing is hidden from them until you confirm.'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('platform.organizations.index') }}">{{ __('Customers') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Specialty review') }}</li>
@endsection

@section('content')
@if ($errors->any())
    <div class="alert alert-danger" role="alert">@foreach ($errors->all() as $message)<div>{{ $message }}</div>@endforeach</div>
@endif

@forelse ($rows as $row)
    @php
        $o = $row['organization']; $e = $row['evidence'];
        $dentalSignals = $e['dental_doctors'] + $e['dental_departments'] + $e['dental_services'] + $e['dental_treatments'];
    @endphp
    <div class="card mb-3" id="org-{{ $o->id }}">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-semibold"><a href="{{ route('platform.organizations.edit', $o) }}">{{ $o->name }}</a></span>
            <span class="text-muted small">{{ __('Suggested: :v1. Dental stays available until you confirm.', ['v1' => $o->primarySpecialty()?->label() ?? '—']) }}</span>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-3 text-center">
                @foreach ([
                    [__('Dental records'), $e['dental_records']], [__('Dental-looking setup'), $dentalSignals], [__('Doctors'), $e['doctors']],
                    [__('Services'), $e['services']], [__('Patients'), $e['patients']], [__('Bills'), $e['invoices']],
                ] as [$label, $value])
                    <div class="col-4 col-md-2"><div class="fs-4 fw-semibold">{{ number_format($value) }}</div><div class="small text-muted">{{ $label }}</div></div>
                @endforeach
            </div>
            @if ($e['hints'])
                <p class="small text-muted mb-3">{{ __('A doctor\'s specialization hints at: :v1. Nothing was enabled automatically; use "Choose another specialty" if it fits.', ['v1' => collect($e['hints'])->map(fn ($h) => \App\Enums\Specialty::from($h)->label())->implode(', ')]) }}</p>
            @endif

            <div class="d-flex flex-wrap gap-2 align-items-start">
                <form method="POST" action="{{ route('platform.organizations.specialty-review.store', $o) }}">@csrf
                    <input type="hidden" name="action" value="keep_dental">
                    <button class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>{{ __('Confirm General Medicine and keep Dental') }}</button>
                </form>

                <form method="POST" action="{{ route('platform.organizations.specialty-review.store', $o) }}"
                      onsubmit="return confirm(@js($e['dental_records'] > 0
                          ? __('This clinic has :n dental records, so Dental cannot be switched off. The request will be refused.', ['n' => number_format($e['dental_records'])])
                          : __('Switch Dental off for :name? It has 0 dental records. They will no longer see the Dental menu, buttons or API.', ['name' => $o->name])))">@csrf
                    <input type="hidden" name="action" value="disable_dental">
                    <button class="btn btn-outline-danger" @disabled($e['dental_records'] > 0) title="{{ $e['dental_records'] > 0 ? __('Not possible: :n dental records exist', ['n' => $e['dental_records']]) : '' }}"><i class="bi bi-slash-circle me-1"></i>{{ __('Confirm and disable Dental') }}</button>
                </form>

                <form method="POST" action="{{ route('platform.organizations.specialty-review.store', $o) }}" class="d-flex flex-wrap gap-2 align-items-center">@csrf
                    <input type="hidden" name="action" value="other">
                    <select name="specialty" class="form-select w-auto" aria-label="{{ __('Specialty') }}" required>
                        <option value="">{{ __('Choose another specialty…') }}</option>
                        @foreach ($options as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </select>
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="disable_dental" value="1" id="dd-{{ $o->id }}" @disabled($e['dental_records'] > 0)><label class="form-check-label small" for="dd-{{ $o->id }}">{{ __('also disable Dental') }}</label></div>
                    <button class="btn btn-outline-secondary">{{ __('Confirm') }}</button>
                </form>
            </div>
            @if ($e['dental_records'] > 0)<div class="form-text mt-2">{{ __('Dental cannot be disabled while any dental record exists (:n found).', ['n' => number_format($e['dental_records'])]) }}</div>@endif
        </div>
    </div>
@empty
    <div class="card"><div class="card-body text-center py-5 text-muted"><i class="bi bi-check2-all fs-1 d-block mb-2"></i>{{ __('No clinic is waiting for a specialty review.') }}</div></div>
@endforelse
@endsection
