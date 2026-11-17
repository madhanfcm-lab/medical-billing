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
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span><i class="bi bi-palette me-2 text-primary"></i>{{ __('Appearance & Display Themes') }}</span>
                <span class="small text-muted fw-normal">{{ __('Instantly saved on this device') }}</span>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-3">{{ __('Choose the visual display theme tailored for your clinical environment. High-contrast medical dark modes prevent ocular fatigue during long diagnostic, consult, and billing shifts.') }}</p>

                <div class="row g-3">
                    <div class="col-sm-6 col-lg-4 col-xl">
                        <div class="theme-card-option js-theme-card" data-theme-val="light" role="button" tabindex="0">
                            <div class="theme-preview-box">
                                <img src="{{ asset('images/themes/preview-light.svg') }}" alt="{{ __('Clinical Light') }}" class="w-100 h-100 object-fit-cover" loading="lazy">
                            </div>
                            <div class="d-flex align-items-center justify-content-between mt-2 pt-1">
                                <div>
                                    <div class="fw-semibold small">{{ __('Clinical Light') }}</div>
                                    <div class="text-muted" style="font-size:.72rem">{{ __('Crisp hospital daylight & slate') }}</div>
                                </div>
                                <span class="theme-check-pill"><i class="bi bi-check-lg"></i></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-4 col-xl">
                        <div class="theme-card-option js-theme-card" data-theme-val="dark" role="button" tabindex="0">
                            <div class="theme-preview-box">
                                <img src="{{ asset('images/themes/preview-dark.svg') }}" alt="{{ __('Obsidian Dark') }}" class="w-100 h-100 object-fit-cover" loading="lazy">
                            </div>
                            <div class="d-flex align-items-center justify-content-between mt-2 pt-1">
                                <div>
                                    <div class="fw-semibold small">{{ __('Obsidian Dark') }}</div>
                                    <div class="text-muted" style="font-size:.72rem">{{ __('Calibrated slate & low glare teal') }}</div>
                                </div>
                                <span class="theme-check-pill"><i class="bi bi-check-lg"></i></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-4 col-xl">
                        <div class="theme-card-option js-theme-card" data-theme-val="navy" role="button" tabindex="0">
                            <div class="theme-preview-box">
                                <img src="{{ asset('images/themes/preview-navy.svg') }}" alt="{{ __('Midnight Navy') }}" class="w-100 h-100 object-fit-cover" loading="lazy">
                            </div>
                            <div class="d-flex align-items-center justify-content-between mt-2 pt-1">
                                <div>
                                    <div class="fw-semibold small">{{ __('Midnight Navy') }}</div>
                                    <div class="text-muted" style="font-size:.72rem">{{ __('Deep oceanic telemetry blue') }}</div>
                                </div>
                                <span class="theme-check-pill"><i class="bi bi-check-lg"></i></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-4 col-xl">
                        <div class="theme-card-option js-theme-card" data-theme-val="emerald" role="button" tabindex="0">
                            <div class="theme-preview-box">
                                <img src="{{ asset('images/themes/preview-emerald.svg') }}" alt="{{ __('Clinical Jade') }}" class="w-100 h-100 object-fit-cover" loading="lazy">
                            </div>
                            <div class="d-flex align-items-center justify-content-between mt-2 pt-1">
                                <div>
                                    <div class="fw-semibold small">{{ __('Clinical Jade') }}</div>
                                    <div class="text-muted" style="font-size:.72rem">{{ __('Therapeutic evergreen night') }}</div>
                                </div>
                                <span class="theme-check-pill"><i class="bi bi-check-lg"></i></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-4 col-xl">
                        <div class="theme-card-option js-theme-card" data-theme-val="ambient" role="button" tabindex="0">
                            <div class="theme-preview-box position-relative">
                                <img src="{{ asset('images/themes/preview-ambient.svg') }}" alt="{{ __('Ambient Studio') }}" class="w-100 h-100 object-fit-cover" loading="lazy">
                                <span class="badge bg-primary position-absolute bottom-0 end-0 m-1 shadow-sm" style="font-size:.62rem;letter-spacing:.02em"><i class="bi bi-image me-1"></i>{{ __('Wallpaper') }}</span>
                            </div>
                            <div class="d-flex align-items-center justify-content-between mt-2 pt-1">
                                <div>
                                    <div class="fw-semibold small">{{ __('Ambient Studio') }}</div>
                                    <div class="text-muted" style="font-size:.72rem">{{ __('Clinical image & frosted glass') }}</div>
                                </div>
                                <span class="theme-check-pill"><i class="bi bi-check-lg"></i></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-between p-3 border rounded-3 mt-3 bg-body-tertiary">
                    <div class="d-flex align-items-center gap-3">
                        <i class="bi bi-display fs-4 text-muted"></i>
                        <div>
                            <div class="fw-semibold small">{{ __('Automatic System Sync') }}</div>
                            <div class="text-muted" style="font-size:.75rem">{!! __('Automatically synchronize appearance with your device\'s operating system setting.') !!}</div>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary js-theme-pick" data-theme-val="system">
                        <span class="d-flex align-items-center gap-1"><i class="bi bi-arrow-repeat"></i><span>{{ __('Sync with OS') }}</span></span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
