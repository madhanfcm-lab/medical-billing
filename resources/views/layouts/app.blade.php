<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}"@if (ui_style() !== '') data-style="{{ ui_style() }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · {{ setting('hospital_name') }}</title>
    @include('partials.assets-head')
    <script>window.CLINIC_STYLE_URL = @json(route('profile.appearance'));</script>
    <script>try {
        // open with labels by default; "Unpin" (stored as 0) returns to the slim rail
        if (localStorage.getItem('sidebarPinned') !== '0') document.documentElement.classList.add('sidebar-pinned');
        // You just clicked a menu item: the new page cannot tell yet that the mouse is still over the menu, so keep it open until the mouse moves away.
        var t = parseInt(sessionStorage.getItem('sidebarKeepOpen') || '0', 10);
        if (t && Date.now() - t < 6000) document.documentElement.classList.add('sidebar-keepopen');
        sessionStorage.removeItem('sidebarKeepOpen');
    } catch (e) {}</script>
    @stack('styles')
</head>
<body>
<div class="app-shell">
    @include('partials.sidebar')
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="app-main">
        @include('partials.topbar')

        <main class="app-content">
            @if (session('impersonator_id'))
                <div class="alert alert-warning py-2 small d-flex align-items-center justify-content-between gap-2 flex-wrap">
                    <span><i class="bi bi-person-badge me-1"></i><strong>{{ __('Support mode.') }}</strong> {{ __('You are signed in as :v1 (:v2). Everything you do is recorded as support.', ['v1' => auth()->user()->name, 'v2' => auth()->user()->email]) }}</span>
                    <form method="POST" action="{{ route('impersonation.stop') }}">@csrf<button class="btn btn-sm btn-dark">{{ __('Return to the platform') }}</button></form>
                </div>
            @endif
            @if (isset($branchSwitcher) && $branchSwitcher['all'])
                <div class="alert alert-warning py-2 small d-flex align-items-center gap-2"><i class="bi bi-buildings"></i><span>{{ __('You are viewing') }} <strong>{{ __('all branches') }}</strong> {{ __('together. Anything you create is saved in') }} <strong>{{ app(\App\Support\CurrentBranch::class)->model()?->name }}</strong>{{ __('; switch branch from the top bar to work in another one.') }}</span></div>
            @endif
            @if (isset($subscription) && in_array($subscription['state'], ['grace', 'readonly'], true))
                <div class="alert {{ $subscription['state'] === 'readonly' ? 'alert-danger' : 'alert-warning' }} py-2 small d-flex align-items-start gap-2">
                    <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                    <span>@if ($subscription['state'] === 'readonly')<strong>{{ __('Read-only.') }}</strong> {{ __('Your subscription ended on :v1. You can still view and print, but nothing new can be saved until it is renewed.', ['v1' => format_date($subscription['until'])]) }}
                        @else<strong>{{ __('Subscription due.') }}</strong> {{ __('Your plan ended on :v1. Please renew to avoid the system becoming read-only.', ['v1' => format_date($subscription['until'])]) }}@endif
                        @if ($subscription['contact']) {{ __('Contact: :v1.', ['v1' => $subscription['contact']]) }}@endif</span>
                </div>
            @elseif (isset($subscription) && $subscription['state'] === 'trial' && $subscription['days'] !== null && $subscription['days'] <= 5 && $subscription['isAdmin'])
                <div class="alert alert-info py-2 small"><i class="bi bi-hourglass-split me-1"></i>{{ __('Your free trial ends :v1 (:v2).', ['v1' => $subscription['days'] <= 0 ? 'today' : 'in '.$subscription['days'].' '.\Illuminate\Support\Str::plural('day', $subscription['days']), 'v2' => format_date($subscription['until'])]) }}@if ($subscription['contact']) {{ __('Contact :v1 to continue.', ['v1' => $subscription['contact']]) }}@endif</div>
            @endif

            @hasSection('hide-header')
            @else
                <div class="page-header">
                    <div>
                        <h1 class="page-title">@yield('title', 'Dashboard')</h1>
                        @hasSection('subtitle')<p class="page-sub">@yield('subtitle')</p>@endif
                        @hasSection('breadcrumbs')
                            <nav aria-label="{{ __('breadcrumb') }}"><ol class="breadcrumb mb-0">
                                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('Home') }}</a></li>
                                @yield('breadcrumbs')
                            </ol></nav>
                        @endif
                    </div>
                    <div class="page-actions">@yield('actions')</div>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

<form id="actionForm" method="POST" class="d-none">@csrf<input type="hidden" name="_method" value="DELETE"></form>

@unless (auth()->user()?->is_super_admin)
    @include('partials.search-modal')
    @include('partials.book-appointment-modal')
    @include('partials.followup-modal')
    @include('partials.remote-modal')
@endunless

@include('partials.assets-scripts')
<script>
    {{-- the patient page shows its own green banner (with print links) for these, so no duplicate toast --}}
    @if (session('success') && ! session()->has('bill_id') && ! session()->has('batch_ref') && ! session('desk')) toastr.success(@json(session('success'))); @endif
    @if (session('error')) toastr.error(@json(session('error'))); @endif
    @if (session('info')) toastr.info(@json(session('info'))); @endif
</script>
@stack('scripts')
</body>
</html>
