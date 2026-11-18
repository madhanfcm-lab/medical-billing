<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Sign in') · {{ setting('hospital_name') }}</title>
    @include('partials.assets-head')
</head>
<body>
<div class="auth-split">
    <aside class="auth-brand @if (login_image_url()) has-photo @endif" @if (login_image_url()) style="background-image: linear-gradient(160deg, rgba(8,40,44,.5), rgba(8,40,44,.82)), url('{{ login_image_url() }}');" @endif>
        <div class="d-flex align-items-center gap-3" style="position:relative;z-index:1">
            @if (logo_url())
                <img src="{{ logo_url() }}" alt="" class="brand-logo">
            @else
                <span class="brand-mark"><i class="bi bi-heart-pulse-fill"></i></span>
            @endif
            <span class="fw-semibold fs-5">{{ setting('hospital_name') }}</span>
        </div>
        <div style="position:relative;z-index:1">
            <h2 class="text-white fw-bold" style="font-size:2.1rem;letter-spacing:-.03em;line-height:1.2;max-width:15ch">{{ __('One desk. One screen. Every patient.') }}</h2>
            <p style="color:rgba(255,255,255,.75);max-width:42ch">{!! __('Register, bill, take payment and book the next visit without leaving the patient\'s page.') !!}</p>
            <ul class="auth-points">
                <li><i class="bi bi-person-lines-fill"></i><span><strong class="text-white d-block">{{ __('Everything on the patient page') }}</strong>{{ __('Visit, bill, payment, EMI and follow-up in one place.') }}</span></li>
                <li><i class="bi bi-calendar2-check"></i><span><strong class="text-white d-block">{{ __('Instalments made simple') }}</strong>{{ __('Flexible payments, automatic schedules, WhatsApp reminders.') }}</span></li>
                <li><i class="bi bi-shield-check"></i><span><strong class="text-white d-block">{{ __('Every rupee traceable') }}</strong>{{ __('Receipts, audit trail and daily collection reports.') }}</span></li>
            </ul>
        </div>
        <div style="color:rgba(255,255,255,.5);font-size:.8rem;position:relative;z-index:1">&copy; {{ now()->year }} {{ setting('hospital_name') }}</div>
    </aside>
    <main class="auth-form-wrap position-relative">
        <div class="position-absolute top-0 end-0 p-3 d-flex align-items-center gap-2">
            <a href="{{ url('/') }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Return to Harya Dental Public Website') }}">
                <i class="bi bi-arrow-left me-1"></i>{{ __('Website') }}
            </a>
            @include('partials.theme-toggle', ['id' => 'guestThemePickerBtn', 'btnClass' => 'btn-sm btn-light'])
        </div>
        <div class="auth-form">
            @yield('content')
        </div>
    </main>
</div>
@include('partials.assets-scripts')
</body>
</html>
