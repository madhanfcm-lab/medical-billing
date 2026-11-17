@php $u = auth()->user(); @endphp
<header class="topbar">
    <button class="btn btn-light btn-icon d-lg-none" id="sidebarToggle" aria-label="{{ __('Open menu') }}"><i class="bi bi-list fs-5"></i></button>

    @if ($u->is_super_admin)
        <div class="topbar-search"></div>
    @else
    <div class="topbar-search">
        <i class="bi bi-search search-ico" aria-hidden="true"></i>
        <input id="globalSearchInput" type="search" class="form-control" placeholder="{{ __('Find a patient: name, phone or ID') }}" autocomplete="off" aria-label="{{ __('Find a patient: name, phone or ID') }}" aria-haspopup="dialog">
        <span class="search-hint d-none d-xl-block"><kbd>/</kbd></span>
    </div>
    @endif

    <div class="ms-auto d-flex align-items-center gap-2">
        @if (isset($branchSwitcher) && $branchSwitcher['branches']->count() > 1)
        @php $cur = $branchSwitcher['current']; @endphp
        <div class="dropdown">
            <button class="btn branch-btn {{ $branchSwitcher['all'] ? 'is-all' : '' }}" data-bs-toggle="dropdown" aria-expanded="false" title="{{ __('Switch branch') }}">
                <i class="bi bi-buildings"></i>
                <span class="d-none d-sm-inline text-start lh-1"><span class="d-block branch-label">{{ __('Branch') }}</span><span class="d-block fw-semibold">{{ $cur?->name ?? 'All branches' }}</span></span>
                <i class="bi bi-chevron-expand small text-muted"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end" style="min-width:240px">
                <li><h6 class="dropdown-header">{{ __('Work in…') }}</h6></li>
                @foreach ($branchSwitcher['branches'] as $b)
                    <li><form method="POST" action="{{ route('branch.switch') }}">@csrf<input type="hidden" name="branch" value="{{ $b->id }}">
                        <button class="dropdown-item d-flex justify-content-between align-items-center">{{ $b->name }}@if ($cur?->id === $b->id)<i class="bi bi-check2 text-success me-0 ms-3"></i>@endif</button></form></li>
                @endforeach
                <li><hr class="dropdown-divider"></li>
                <li><form method="POST" action="{{ route('branch.switch') }}">@csrf<input type="hidden" name="branch" value="all">
                    <button class="dropdown-item d-flex justify-content-between align-items-center"><span><i class="bi bi-collection"></i>{{ __('All branches') }} <span class="text-muted small">{{ __('(view)') }}</span></span>@if ($branchSwitcher['all'])<i class="bi bi-check2 text-success me-0 ms-3"></i>@endif</button></form></li>
            </ul>
        </div>
        @endif

        @canany(['patients.manage', 'invoices.create', 'visits.manage', 'appointments.manage', 'followups.manage', 'emi.manage', 'attendance.manage'])
        <div class="dropdown">
            <button class="btn btn-primary" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-plus-lg me-1"></i><span class="d-none d-sm-inline">{{ __('New') }}</span></button>
            <ul class="dropdown-menu dropdown-menu-end" style="min-width:230px">
                <li><h6 class="dropdown-header">{{ __('Create') }}</h6></li>
                @can('patients.manage')<li><a class="dropdown-item" href="{{ route('patients.create') }}" data-modal-form><i class="bi bi-person-plus"></i>{{ __('Register patient') }}</a></li>@endcan
                @can('invoices.create')<li><a class="dropdown-item" href="{{ route('invoices.create') }}"><i class="bi bi-receipt"></i>{{ __('New bill') }}</a></li>@endcan
                @can('visits.manage')<li><a class="dropdown-item" href="{{ route('visits.create') }}" data-modal-form><i class="bi bi-clipboard2-plus"></i>{{ __('Record visit') }}</a></li>@endcan
                @can('appointments.manage')<li><a class="dropdown-item" href="{{ route('appointments.create') }}" data-book-appt><i class="bi bi-calendar-plus"></i>{{ __('Book appointment') }}</a></li>@endcan
                @can('followups.manage')<li><a class="dropdown-item" href="{{ route('follow-ups.create') }}" data-followup-new ><i class="bi bi-telephone-plus"></i>{{ __('Set follow-up') }}</a></li>@endcan
                @can('emi.manage')<li><a class="dropdown-item" href="{{ route('emi-plans.create') }}" data-modal-form><i class="bi bi-calendar2-plus"></i>{{ __('New EMI plan') }}</a></li>@endcan
                @can('attendance.manage')<li><hr class="dropdown-divider"><a class="dropdown-item" href="{{ route('attendance.index') }}"><i class="bi bi-person-check"></i>{{ __('Take attendance') }}</a></li>@endcan
            </ul>
        </div>
        @endcanany

        <span class="text-muted small d-none d-md-inline px-2"><i class="bi bi-calendar3 me-1"></i>{{ now()->translatedFormat('D, d-m-Y') }}</span>

        @include('partials.locale-switcher')
        <a href="{{ url('/') }}" target="_blank" class="btn btn-light btn-icon" title="{{ __('View Public Website') }}"><i class="bi bi-globe"></i></a>

        <div class="dropdown">
            <button class="btn btn-light btn-icon" id="themePickerBtn" data-bs-toggle="dropdown" aria-expanded="false" title="{{ __('Switch display theme') }}" aria-label="{{ __('Theme appearance') }}">
                <i class="bi bi-sun-fill theme-icon-active fs-6 text-warning"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end theme-menu-dropdown" style="min-width: 220px">
                <li><h6 class="dropdown-header d-flex justify-content-between align-items-center"><span>{{ __('Appearance Theme') }}</span><span class="badge bg-secondary text-muted" style="font-size:.65rem">{{ __('Display') }}</span></h6></li>
                <li>
                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between js-theme-pick" data-theme-val="light">
                        <span class="d-flex align-items-center gap-2">
                            <span class="theme-swatch swatch-light"></span>
                            <span>{{ __('Clinical Light') }}</span>
                        </span>
                        <i class="bi bi-check2 text-primary theme-check d-none"></i>
                    </button>
                </li>
                <li>
                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between js-theme-pick" data-theme-val="dark">
                        <span class="d-flex align-items-center gap-2">
                            <span class="theme-swatch swatch-dark"></span>
                            <span>{{ __('Obsidian Dark') }}</span>
                        </span>
                        <i class="bi bi-check2 text-primary theme-check d-none"></i>
                    </button>
                </li>
                <li>
                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between js-theme-pick" data-theme-val="navy">
                        <span class="d-flex align-items-center gap-2">
                            <span class="theme-swatch swatch-navy"></span>
                            <span>{{ __('Midnight Navy') }}</span>
                        </span>
                        <i class="bi bi-check2 text-primary theme-check d-none"></i>
                    </button>
                </li>
                <li>
                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between js-theme-pick" data-theme-val="emerald">
                        <span class="d-flex align-items-center gap-2">
                            <span class="theme-swatch swatch-emerald"></span>
                            <span>{{ __('Clinical Jade') }}</span>
                        </span>
                        <i class="bi bi-check2 text-primary theme-check d-none"></i>
                    </button>
                </li>
                <li>
                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between js-theme-pick" data-theme-val="ambient">
                        <span class="d-flex align-items-center gap-2">
                            <span class="theme-swatch swatch-ambient"></span>
                            <span>{{ __('Ambient Studio') }} <span class="badge bg-primary-subtle text-primary ms-1" style="font-size:.65rem">{{ __('Image') }}</span></span>
                        </span>
                        <i class="bi bi-check2 text-primary theme-check d-none"></i>
                    </button>
                </li>
                <li><hr class="dropdown-divider my-1"></li>
                <li>
                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between js-theme-pick" data-theme-val="system">
                        <span class="d-flex align-items-center gap-2">
                            <i class="bi bi-display text-secondary"></i>
                            <span>{{ __('Match System') }}</span>
                        </span>
                        <i class="bi bi-check2 text-primary theme-check d-none"></i>
                    </button>
                </li>
            </ul>
        </div>

        <div class="dropdown">
            <button class="user-btn" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="avatar">{{ strtoupper(substr($u->name, 0, 1)) }}</span>
                <span class="d-none d-md-block text-start lh-1 pe-1">
                    <span class="d-block fw-semibold small">{{ $u->name }}</span>
                    <span class="text-muted" style="font-size:.72rem">{{ \App\Enums\Role::tryFrom((string) $u->role_name)?->label() }}</span>
                </span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end" style="min-width:200px">
                @unless ($u->is_super_admin)
                <li><a class="dropdown-item" href="{{ route('profile.edit') }}"><i class="bi bi-person"></i>{{ __('My profile') }}</a></li>
                <li><a class="dropdown-item" href="{{ route('help') }}"><i class="bi bi-life-preserver"></i>{{ __('How it works') }}</a></li>
                <li><hr class="dropdown-divider"></li>
                @endunless
                <li>
                    <form method="POST" action="{{ route('logout') }}">@csrf
                        <button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right text-danger"></i>{{ __('Log out') }}</button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>
