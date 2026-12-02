@extends('layouts.app')
@section('title', __('My Profile'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('My Profile') }}</li>@endsection

@section('content')
<div class="row g-4">
    <div class="col-lg-6">
        <form method="POST" action="{{ route('profile.update') }}" class="card" novalidate data-loading-form>
            @csrf @method('PATCH')
            <div class="card-header">{{ __('Profile information') }}</div>
            <div class="card-body vstack gap-3">
                <div>@include('partials.field', ['name' => 'name', 'label' => __('Name'), 'value' => $user->name, 'required' => true])</div>
                <div>@include('partials.field', ['name' => 'email', 'label' => __('E-mail'), 'type' => 'email', 'value' => $user->email, 'required' => true])</div>
            </div>
            <div class="card-footer text-end"><button class="btn btn-primary">{{ __('Save') }}</button></div>
        </form>
    </div>
    <div class="col-lg-6">
        <form method="POST" action="{{ route('password.update') }}" class="card" novalidate data-loading-form>
            @csrf @method('PUT')
            <div class="card-header">{{ __('Change password') }}</div>
            <div class="card-body vstack gap-3">
                <div>@include('partials.field', ['name' => 'current_password', 'bag' => 'updatePassword', 'label' => __('Current password'), 'type' => 'password', 'required' => true, 'autocomplete' => 'current-password'])</div>
                <div>@include('partials.field', ['name' => 'password', 'bag' => 'updatePassword', 'label' => __('New password'), 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'help' => __('Minimum 8 characters.')])</div>
                <div>@include('partials.field', ['name' => 'password_confirmation', 'bag' => 'updatePassword', 'label' => __('Confirm new password'), 'type' => 'password', 'required' => true, 'autocomplete' => 'new-password'])</div>
            </div>
            <div class="card-footer text-end"><button class="btn btn-primary">{{ __('Update password') }}</button></div>
        </form>
    </div>
    <div class="col-12" id="appearance">
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span><i class="bi bi-palette2 me-2 text-primary"></i>{{ __('Visual style') }}</span>
                <span class="small text-muted fw-normal">{{ __('Preview any style first. Applying saves it to your account.') }}</span>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    @foreach (ui_styles() as $sid => $st)
                        <div class="col-sm-6 col-xl-4">
                            <div class="style-card" data-style-val="{{ $sid }}" data-style-name="{{ $st['name'] }}" data-style-preview role="button" tabindex="0" aria-label="{{ __('Preview :name', ['name' => $st['name']]) }}">
                                <div class="style-previews">
                                    <div class="style-mini" data-style="{{ $sid }}" data-theme="light" aria-hidden="true"><div class="m-side"><i class="on"></i><i></i><i></i><i></i></div><div class="m-body"><div class="m-top"></div><div class="m-row"><div class="m-card"><b></b><b class="v"></b><em></em></div><div class="m-card"><b></b><b class="v"></b></div></div></div></div>
                                    <div class="style-mini" data-style="{{ $sid }}" data-theme="dark" aria-hidden="true"><div class="m-side"><i class="on"></i><i></i><i></i><i></i></div><div class="m-body"><div class="m-top"></div><div class="m-row"><div class="m-card"><b></b><b class="v"></b><em></em></div><div class="m-card"><b></b><b class="v"></b></div></div></div></div>
                                </div>
                                <div class="style-swatches" aria-hidden="true">@foreach ($st['swatches'] as $c)<span style="background:{{ $c }}"></span>@endforeach</div>
                                <div class="mt-2 flex-grow-1">
                                    <div class="fw-semibold">{{ $st['name'] }} @if ($sid === 'classic')<span class="badge text-bg-light border fw-normal">{{ __('original') }}</span>@endif</div>
                                    <div class="text-muted small">{{ $st['tagline'] }}</div>
                                    <div class="text-muted" style="font-size:.72rem">{{ __('Light and Dark') }}@if (! empty($st['glass'])) · {{ __('uses frosted surfaces') }}@endif</div>
                                </div>
                                <div class="d-flex gap-2 mt-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary flex-fill" data-style-preview>{{ __('Preview') }}</button>
                                    <button type="button" class="btn btn-sm btn-primary flex-fill" data-style-apply><span class="style-on">{{ __('Applied') }}</span><span class="style-off">{{ __('Apply style') }}</span></button>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="text-muted small mt-3 mb-0"><i class="bi bi-info-circle me-1"></i>{{ __('Clinical status colours (success, warning, danger, pending) stay the same in every style. Printed prescriptions, bills and reports are not affected.') }}</p>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span><i class="bi bi-circle-half me-2 text-primary"></i>{{ __('Light or Dark') }}</span>
                <span class="small text-muted fw-normal">{{ __('Instantly saved on this device') }}</span>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-3">{{ __('Choose Light or Dark. The choice is remembered on this device and works with every visual style.') }}</p>

                <div class="row g-3">
                    <div class="col-sm-6 col-lg-4">
                        <div class="theme-card-option js-theme-card" data-theme-val="light" role="button" tabindex="0">
                            <div class="theme-preview-box">
                                <img src="{{ asset('images/themes/preview-light.svg') }}" alt="{{ __('Light') }}" class="w-100 h-100 object-fit-cover" loading="lazy">
                            </div>
                            <div class="d-flex align-items-center justify-content-between mt-2 pt-1">
                                <div>
                                    <div class="fw-semibold small">{{ __('Light') }}</div>
                                    <div class="text-muted" style="font-size:.72rem">{{ __('Bright and clean, for well-lit rooms') }}</div>
                                </div>
                                <span class="theme-check-pill"><i class="bi bi-check-lg"></i></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-4">
                        <div class="theme-card-option js-theme-card" data-theme-val="dark" role="button" tabindex="0">
                            <div class="theme-preview-box">
                                <img src="{{ asset('images/themes/preview-dark.svg') }}" alt="{{ __('Dark') }}" class="w-100 h-100 object-fit-cover" loading="lazy">
                            </div>
                            <div class="d-flex align-items-center justify-content-between mt-2 pt-1">
                                <div>
                                    <div class="fw-semibold small">{{ __('Dark') }}</div>
                                    <div class="text-muted" style="font-size:.72rem">{{ __('Low glare, easy on the eyes at night') }}</div>
                                </div>
                                <span class="theme-check-pill"><i class="bi bi-check-lg"></i></span>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>
@endsection
