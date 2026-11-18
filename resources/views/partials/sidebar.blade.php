@php
    $specialtyGate = app(\App\Services\SpecialtyService::class);
    $newEnquiries = auth()->user()->can('enquiries.view') && Route::has('enquiries.index') ? \App\Models\Enquiry::query()->where('status', 'new')->count() : 0;
    // Each group is hidden entirely when the user may not see any of its items.
    // Wording is plain on purpose: "Bills" and "Receipts" are what the front desk actually says.
    $groups = [
        ['title' => __('Platform'), 'items' => [
            ['Customers', 'bi-building', 'platform.organizations.index', 'platform.organizations.*', 'platform'],
            ['Payments received', 'bi-cash-coin', 'platform.payments.index', 'platform.payments.*', 'platform'],
            ['Activity', 'bi-clock-history', 'platform.activity.index', 'platform.activity.*', 'platform'],
        ]],
        ['title' => null, 'items' => [
            ['Dashboard', 'bi-grid-1x2', 'dashboard', 'dashboard', 'dashboard.view'],
        ]],
        ['title' => __('Front desk'), 'items' => [
            ['Patients', 'bi-people', 'patients.index', 'patients.*', 'patients.view'],
            ['Appointments', 'bi-calendar-event', 'appointments.index', 'appointments.index|appointments.create|appointments.edit|appointments.show|appointments.slip', 'appointments.view'],
            ['Calendar', 'bi-calendar3', 'appointments.calendar', 'appointments.calendar*', 'appointments.view'],
            ['Enquiries', 'bi-chat-left-text', 'enquiries.index', 'enquiries.*', 'enquiries.view'],
            ['Visits', 'bi-clipboard2-pulse', 'visits.index', 'visits.*', 'visits.view'],
            ['Bills', 'bi-receipt', 'invoices.index', 'invoices.*', 'invoices.view'],
            ['Receipts', 'bi-cash-stack', 'payments.index', 'payments.*', 'payments.collect'],
            ['Follow-ups', 'bi-telephone-outbound', 'follow-ups.index', 'follow-ups.*', 'followups.view'],
        ]],
        ['title' => __('Instalments'), 'items' => [
            ['EMI Plans', 'bi-calendar2-check', 'emi-plans.index', 'emi-plans.index|emi-plans.create|emi-plans.show', 'emi.view'],
            ['EMI Dues', 'bi-alarm', 'emi-plans.dues', 'emi-plans.dues', 'emi.view'],
        ]],
        ['title' => __('Team'), 'items' => [
            ['Attendance', 'bi-person-check', 'attendance.index', 'attendance.*', 'attendance.view'],
            ['Employees', 'bi-person-vcard', 'employees.index', 'employees.*', 'employees.manage'],
            ['Salary', 'bi-wallet2', 'salary-payments.index', 'salary-payments.*', 'salary.manage'],
        ]],
        ['title' => __('Insights'), 'items' => [
            ['Reports', 'bi-bar-chart-line', 'reports.index', 'reports.*', 'reports.view'],
            ['Website visitors', 'bi-graph-up-arrow', 'website.visitors', 'website.visitors', 'website.manage'],
            ['Audit log', 'bi-shield-check', 'audit.index', 'audit.*', 'audit.view'],
        ]],
        ['title' => __('Setup'), 'items' => [
            ['Departments', 'bi-diagram-3', 'departments.index', 'departments.*', 'masters.manage'],
            ['Doctors', 'bi-person-badge', 'doctors.index', 'doctors.*', 'masters.manage'],
            ['Services', 'bi-list-check', 'services.index', 'services.*', 'masters.manage'],
            ['Website', 'bi-globe2', 'website.content', 'website.content*|website.treatments.*|website.gallery.*|website.articles.*|website.cases.*|website.seo', 'website.manage'],
            ['Branches', 'bi-buildings', 'branches.index', 'branches.*', 'branches.manage'],
            ['Settings', 'bi-gear', 'settings.edit', 'settings.*', 'settings.manage'],
            ['Subscription', 'bi-credit-card-2-front', 'subscription.show', 'subscription.*', 'settings.manage'],
            ['Users', 'bi-person-gear', 'users.index', 'users.*', 'users.manage'],
        ]],
        ['title' => null, 'items' => [
            ['How it works', 'bi-life-preserver', 'help', 'help', 'dashboard.view'],
        ]],
    ];

    // Modules add their menu items from config/nav/*.php (each file returns a list of ['title' => ..., 'items' => [[label, icon, route, active-pattern, permission], ...]]).
    foreach (glob(config_path('nav/*.php')) ?: [] as $navFile) {
        foreach ((array) require $navFile as $extra) {
            $found = false;
            foreach ($groups as &$g) {
                if ($extra['title'] !== null && $g['title'] === $extra['title']) { $g['items'] = array_merge($g['items'], $extra['items']); $found = true; break; }
            }
            unset($g);
            if (! $found) { array_splice($groups, count($groups) - 1, 0, [$extra]); }
        }
    }
@endphp
<aside class="sidebar" id="sidebar">
    <a href="{{ route('dashboard') }}" class="sidebar-brand">
        @if (logo_url())
            <img src="{{ logo_url() }}" alt="" class="brand-logo">
        @else
            <span class="brand-mark"><i class="bi bi-heart-pulse-fill"></i></span>
        @endif
        <span class="brand-name">{{ setting('hospital_name') }}</span>
    </a>

    <nav class="sidebar-nav" aria-label="{{ __('Main') }}">
        @foreach ($groups as $group)
            @php $visible = array_filter($group['items'], fn ($i) => auth()->user()->can($i[4]) && Route::has($i[2]) && (! isset($i[5]) || $specialtyGate->allowsCurrent($i[5]))); @endphp
            @if ($visible)
                @if ($group['title'])<div class="nav-heading">{{ __($group['title']) }}</div>@endif
                @foreach ($visible as [$label, $icon, $route, $active])
                    <a href="{{ route($route) }}" title="{{ __($label) }}" class="nav-item-link {{ request()->routeIs(...explode('|', $active)) ? 'active' : '' }}">
                        <i class="bi {{ $icon }}"></i><span>{{ __($label) }}</span>@if ($route === 'enquiries.index' && $newEnquiries > 0)<b class="nav-badge">{{ $newEnquiries > 99 ? '99+' : $newEnquiries }}</b>@endif
                    </a>
                @endforeach
            @endif
        @endforeach
    </nav>

    <div class="sidebar-foot">
        <button type="button" class="sidebar-pin" id="sidebarPin" title="{{ __('Keep the menu open') }}"><i class="bi bi-pin-angle"></i><span>{{ __('Pin menu open') }}</span></button>
    </div>
</aside>
