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
            ['Website enquiries', 'bi-megaphone', 'platform.site-enquiries.index', 'platform.site-enquiries.*', 'platform'],
            ['Website', 'bi-globe2', 'platform.website.settings', 'platform.website.*', 'platform'],
        ]],
        ['title' => null, 'items' => [
            ['Dashboard', 'bi-grid-1x2', 'dashboard', 'dashboard', 'dashboard.view'],
        ]],
        ['title' => __('Front desk'), 'items' => [
            ['Patients', 'bi-people', 'patients.index', 'patients.*', 'patients.view'],
            ['Appointments', 'bi-calendar-event', 'appointments.index', 'appointments.index|appointments.create|appointments.edit|appointments.show|appointments.slip', 'appointments.view'],
            ['Calendar', 'bi-calendar3', 'appointments.calendar', 'appointments.calendar*', 'appointments.view'],
            ['Waiting queue', 'bi-hourglass-split', 'appointments.queue', 'appointments.queue', 'appointments.view'],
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
            ['Audit log', 'bi-shield-check', 'audit.index', 'audit.*', 'audit.view'],
        ]],
        ['title' => __('Setup'), 'items' => [
            ['Departments', 'bi-diagram-3', 'departments.index', 'departments.*', 'masters.manage'],
            ['Doctors', 'bi-person-badge', 'doctors.index', 'doctors.*', 'masters.manage'],
            ['Services', 'bi-list-check', 'services.index', 'services.*', 'masters.manage'],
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

    // Groups appear in this order; a module's own group (any other title) sits just before "Team"; ungrouped entries (null title) keep their place.
    $order = ['Platform', 'Front desk', 'Clinical', 'Instalments', 'Finance', 'Inventory', 'Team', 'Insights', 'Setup'];
    $rank = fn ($g) => $g['title'] === null ? ($g['items'][0][0] === 'Dashboard' ? 1.5 : 99) : (($i = array_search($g['title'], $order, true)) === false ? array_search('Team', $order, true) + 0.5 : $i + 1);
    usort($groups, fn ($x, $y) => $rank($x) <=> $rank($y));
    $groups = array_values($groups);

    // Only what this person may open, in this clinic's specialties.
    $user = auth()->user();
    foreach ($groups as $gi => $g) {
        $groups[$gi]['visible'] = array_values(array_filter($g['items'], fn ($i) => (request()->attributes->get('host_surface') !== 'admin' || str_starts_with($i[2], 'platform.')) && $user->can($i[4]) && Route::has($i[2]) && (! isset($i[5]) || ($i[5] === 'pharmacy' ? app(\App\Services\PharmacyService::class)->enabled() : ($i[5] === 'care_plans' ? \App\Support\CarePlanAccess::available() : $specialtyGate->allowsCurrent($i[5]))))));
    }
    $totalEntries = array_sum(array_map(fn ($g) => count($g['visible']), $groups));
    // Short menus (receptionist, doctor) show everything open. A long menu keeps only the daily groups open, plus the group holding the current page.
    $dailyGroups = ['Front desk', 'Clinical', 'Instalments', 'Platform'];
    foreach ($groups as $gi => $g) {
        $hasActive = false;
        foreach ($g['visible'] as $i) { if (request()->routeIs(...explode('|', $i[3]))) { $hasActive = true; break; } }
        $groups[$gi]['key'] = \Illuminate\Support\Str::slug($g['title'] ?? 'main');
        $groups[$gi]['open'] = $g['title'] === null || $totalEntries <= 14 || in_array($g['title'], $dailyGroups, true) || $hasActive;
    }
@endphp
<aside class="sidebar" id="sidebar" data-user="{{ $user->id }}">
    <a href="{{ route('dashboard') }}" class="sidebar-brand">
        @if (logo_url())
            <img src="{{ logo_url() }}" alt="" class="brand-logo">
        @else
            <span class="brand-mark"><i class="bi bi-heart-pulse-fill"></i></span>
        @endif
        <span class="brand-name">{{ setting('hospital_name') }}</span>
    </a>

    @if ($totalEntries > 12)
        <div class="nav-filter"><i class="bi bi-funnel" aria-hidden="true"></i><input type="search" id="navFilter" class="form-control form-control-sm" placeholder="{{ __('Filter the menu') }}" aria-label="{{ __('Filter the menu') }}" autocomplete="off"></div>
    @endif

    <nav class="sidebar-nav" aria-label="{{ __('Main') }}">
        @foreach ($groups as $group)
            @if ($group['visible'])
                @if ($group['title'])
                    <div class="nav-group {{ $group['open'] ? '' : 'is-collapsed' }}" data-group="{{ $group['key'] }}">
                        <button type="button" class="nav-heading nav-group-toggle" aria-expanded="{{ $group['open'] ? 'true' : 'false' }}" aria-controls="navgrp-{{ $group['key'] }}"><span>{{ __($group['title']) }}</span><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                        <div class="nav-group-items" id="navgrp-{{ $group['key'] }}">
                @endif
                @foreach ($group['visible'] as [$label, $icon, $route, $active])
                    <a href="{{ route($route) }}" title="{{ __($label) }}" @if (request()->routeIs(...explode('|', $active))) aria-current="page" @endif class="nav-item-link {{ request()->routeIs(...explode('|', $active)) ? 'active' : '' }}">
                        <i class="bi {{ $icon }}"></i><span>{{ __($label) }}</span>@if ($route === 'enquiries.index' && $newEnquiries > 0)<b class="nav-badge">{{ $newEnquiries > 99 ? '99+' : $newEnquiries }}</b>@endif
                    </a>
                @endforeach
                @if ($group['title'])
                        </div>
                    </div>
                @endif
            @endif
        @endforeach
        <div class="nav-empty d-none" id="navEmpty">{{ __('No menu item matches.') }}</div>
    </nav>

    <div class="sidebar-foot">
        <button type="button" class="sidebar-pin" id="sidebarPin" title="{{ __('Keep the menu open') }}"><i class="bi bi-pin-angle"></i><span>{{ __('Pin menu open') }}</span></button>
    </div>
</aside>
<script>
(function () {
    var side = document.getElementById('sidebar'); if (!side) return;
    var key = 'navGroups:' + side.getAttribute('data-user'), saved = {};
    try { saved = JSON.parse(localStorage.getItem(key) || '{}') || {}; } catch (e) {}
    function set(g, open) { g.classList.toggle('is-collapsed', !open); g.querySelector('.nav-group-toggle').setAttribute('aria-expanded', open ? 'true' : 'false'); }
    side.querySelectorAll('.nav-group').forEach(function (g) {
        var k = g.getAttribute('data-group');
        // the group holding the current page is always open; otherwise the remembered choice wins over the default
        if (k in saved && !g.querySelector('.nav-item-link.active')) set(g, !!saved[k]);
    });
    side.addEventListener('click', function (e) {
        var b = e.target.closest ? e.target.closest('.nav-group-toggle') : null; if (!b) return;
        var g = b.parentNode, open = g.classList.contains('is-collapsed'); set(g, open); saved[g.getAttribute('data-group')] = open ? 1 : 0;
        try { localStorage.setItem(key, JSON.stringify(saved)); } catch (err) {}
    });
    // Keep the menu where it was: a page load must not send it back to the top. The scroll position is remembered for this
    // tab, and if the current page's item is still out of view it is scrolled to the middle of the menu.
    var nav = side.querySelector('.sidebar-nav'), sk = 'navScroll:' + side.getAttribute('data-user');
    if (nav) {
        var restore = function () {
            var y = NaN; try { y = parseInt(sessionStorage.getItem(sk) || '', 10); } catch (e) {}
            if (!isNaN(y)) nav.scrollTop = y;
            var act = nav.querySelector('.nav-item-link.active');
            if (act) {
                var r = act.getBoundingClientRect(), n = nav.getBoundingClientRect();
                if (n.height > 0 && (r.top < n.top + 8 || r.bottom > n.bottom - 8)) nav.scrollTop += (r.top - n.top) - (n.height / 2) + (r.height / 2);
            }
        };
        var save = function () { try { sessionStorage.setItem(sk, String(Math.round(nav.scrollTop))); } catch (e) {} };
        restore();
        document.addEventListener('DOMContentLoaded', restore);   // again once fonts and icons have settled the heights
        nav.addEventListener('scroll', save, { passive: true });
        side.addEventListener('click', save);
        window.addEventListener('pagehide', save);
    }
    var f = document.getElementById('navFilter');
    if (f) f.addEventListener('input', function () {
        var q = f.value.trim().toLowerCase(), any = false;
        side.classList.toggle('is-filtering', q !== '');
        side.querySelectorAll('.nav-item-link').forEach(function (a) { var hit = q === '' || a.textContent.toLowerCase().indexOf(q) !== -1; a.classList.toggle('d-none', !hit); if (hit) any = true; });
        side.querySelectorAll('.nav-group').forEach(function (g) { g.classList.toggle('d-none', q !== '' && !g.querySelector('.nav-item-link:not(.d-none)')); });
        document.getElementById('navEmpty').classList.toggle('d-none', any || q === '');
    });
})();
</script>
