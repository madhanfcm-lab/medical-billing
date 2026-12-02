@extends('layouts.app')
@section('title', __('Dashboard'))
@section('hide-header', '1')

@section('content')
@php
    $hour = (int) now()->format('G');
    $hello = $hour < 12 ? __('Good morning') : ($hour < 17 ? __('Good afternoon') : __('Good evening'));
    $first = \Illuminate\Support\Str::of(auth()->user()->name)->replaceMatches('/^(Dr\.?|Mr\.?|Mrs\.?|Ms\.?)\s+/i', '')->before(' ');
    $trend = $collection_30_days;
    $trendTotal = array_sum($trend['data']);
    $modeTotal = array_sum($collection_by_mode['data']);
    // Which blocks to show. Admin: money and attention items. Doctor: today's patients and visits (no money).
    // Everyone else with front-desk rights (reception): appointments, check-ins, dues, follow-ups.
    $viewer = auth()->user();
    $isAdmin = $viewer->hasRole(\App\Enums\Role::Admin->value);
    $isDoctor = ! $isAdmin && $viewer->can('visits.manage') && ! $viewer->can('payments.collect');
    $showMoney = ! $isDoctor;
    $inventoryAlerts = $viewer->can('inventory.view') && Route::has('inventory.alerts') ? app(\App\Services\InventoryAlertService::class)->summary() : null;
@endphp

@include('platform._review-banner')
@include('dashboard._setup-guide')

<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
        <h1 class="greeting">{{ $hello }}, {{ $first }}</h1>
        <p class="page-sub mb-0">{{ __(':v1 · here\'s how the clinic is doing today.', ['v1' => now()->translatedFormat('l, d-m-Y')]) }}</p>
    </div>
</div>

{{-- Quick actions: the things done most at the front desk --}}
<div class="row g-3 mb-4">
    @can('patients.manage')
        <div class="col-6 col-xl-3"><a href="{{ route('patients.create') }}" data-modal-form class="quick-tile primary"><span class="qi"><i class="bi bi-person-plus"></i></span><span><span class="qt d-block">{{ __('Register patient') }}</span><span class="qs">{{ __('New patient, then bill') }}</span></span></a></div>
    @endcan
    <div class="col-6 col-xl-3"><a href="#" class="quick-tile js-focus-search"><span class="qi"><i class="bi bi-search"></i></span><span><span class="qt d-block">{{ __('Find a patient') }}</span><span class="qs">{{ __('Name, phone or ID') }}</span></span></a></div>
    @can('invoices.create')
        <div class="col-6 col-xl-3"><a href="{{ route('invoices.create') }}" class="quick-tile"><span class="qi"><i class="bi bi-receipt"></i></span><span><span class="qt d-block">{{ __('New bill') }}</span><span class="qs">{{ __('Bill and take payment') }}</span></span></a></div>
    @endcan
    @can('appointments.view')
        <div class="col-6 col-xl-3"><a href="{{ route('appointments.index') }}" class="quick-tile"><span class="qi"><i class="bi bi-calendar-event"></i></span><span><span class="qt d-block">{{ __('Appointments today') }}</span><span class="qs">{{ __(':v1 booked', ['v1' => $cards['today_appointments']]).($cards['appointments_to_confirm'] > 0 ? ' · '.__(':v1 to confirm', ['v1' => $cards['appointments_to_confirm']]) : '') }}</span></span></a></div>
    @endcan
    @can('enquiries.view')
        <div class="col-6 col-xl-3"><a href="{{ route('enquiries.index') }}" class="quick-tile"><span class="qi"><i class="bi bi-chat-left-text"></i></span><span><span class="qt d-block">{{ __('New enquiries') }}</span><span class="qs">{{ $cards['new_enquiries'] > 0 ? __(':v1 waiting for a call', ['v1' => $cards['new_enquiries']]) : __('Nobody waiting') }}</span></span></a></div>
    @endcan
    @can('followups.view')
        <div class="col-6 col-xl-3"><a href="{{ route('follow-ups.index') }}" class="quick-tile"><span class="qi"><i class="bi bi-telephone-outbound"></i></span><span><span class="qt d-block">{{ __('Follow-ups today') }}</span><span class="qs">{{ __(':v1 scheduled', ['v1' => $cards['today_followups']]) }}</span></span></a></div>
    @endcan
    @cannot('patients.manage')
        @can('attendance.manage')
        <div class="col-6 col-xl-3"><a href="{{ route('attendance.index') }}" class="quick-tile"><span class="qi"><i class="bi bi-person-check"></i></span><span><span class="qt d-block">{{ __('Take attendance') }}</span><span class="qs">{!! __('Mark today\'s staff') !!}</span></span></a></div>
        @endcan
    @endcannot
</div>

{{-- Numbers --}}
@php
    $tiles = [
        ['key' => 'today_collection', 'label' => __("Today's collection"), 'icon' => 'bi-cash-coin', 'tone' => 'success', 'money' => true],
        ['key' => 'month_collection', 'label' => __('This month'), 'icon' => 'bi-calendar-check', 'tone' => 'primary', 'money' => true],
        ['key' => 'total_outstanding', 'label' => __('Total outstanding'), 'icon' => 'bi-hourglass-split', 'tone' => 'danger', 'money' => true],
        ['key' => 'today_patients', 'label' => __("Today's patients"), 'icon' => 'bi-people', 'tone' => 'info'],
        ['key' => 'staff_present', 'label' => __('Staff present'), 'icon' => 'bi-person-check', 'tone' => 'secondary'],
    ];
@endphp
@php
    // the doctor sees no money; reception sees today's money and dues; the monthly total is for the admin
    $tiles = array_values(array_filter($tiles, fn ($t) => match ($t['key']) {
        'today_collection', 'total_outstanding' => $showMoney,
        'month_collection' => $isAdmin,
        'staff_present' => $isAdmin || $viewer->can('attendance.view'),
        default => true,
    }));
@endphp
<div class="row g-3 mb-4">
    @foreach ($tiles as $t)
        <div class="col-6 col-lg-4 {{ count($tiles) >= 5 ? 'col-xl' : 'col-xl-3' }}"><div class="card stat-card h-100"><div class="card-body d-flex align-items-center gap-3">
            <span class="stat-icon bg-{{ $t['tone'] }}-subtle text-{{ $t['tone'] }}"><i class="bi {{ $t['icon'] }}"></i></span>
            <div><div class="stat-label">{{ $t['label'] }}</div><div class="stat-value">{{ !empty($t['money']) ? money($cards[$t['key']]) : $cards[$t['key']] }}</div></div>
        </div></div></div>
    @endforeach
</div>

<div class="row g-3 mb-4">
    {{-- Needs attention --}}
    <div class="col-lg-4 d-flex flex-column gap-3">
        <div class="card" id="dash-attention">
            <div class="card-header">{{ __('Needs attention') }}</div>
            <div class="card-body d-grid gap-2">
                @if ($showMoney)
                @can('emi.view')
                <a href="{{ route('emi-plans.dues') }}" class="attn {{ $cards['overdue_emis'] ? 'bad' : 'ok' }}"><span class="n">{{ $cards['overdue_emis'] }}</span><span><strong class="d-block">{{ __('Overdue EMI instalments') }}</strong><span class="small text-muted">{{ $cards['overdue_emis'] ? __('Send a WhatsApp reminder') : __('Everyone is up to date') }}</span></span><i class="bi bi-chevron-right ms-auto text-muted"></i></a>
                @endcan
                @endif
                @can('followups.view')
                <a href="{{ route('follow-ups.index', ['tab' => 'missed']) }}" class="attn {{ $cards['missed_followups'] ? 'warn' : 'ok' }}"><span class="n">{{ $cards['missed_followups'] }}</span><span><strong class="d-block">{{ __('Missed follow-ups') }}</strong><span class="small text-muted">{{ $cards['missed_followups'] ? __('Call or reschedule') : __('None missed') }}</span></span><i class="bi bi-chevron-right ms-auto text-muted"></i></a>
                @endcan
                @if ($showMoney)
                @can('invoices.view')
                <a href="{{ route('invoices.index') }}" class="attn {{ $cards['unpaid_bills'] ? 'warn' : 'ok' }}"><span class="n">{{ $cards['unpaid_bills'] }}</span><span><strong class="d-block">{{ __('Bills with a balance') }}</strong><span class="small text-muted">{{ $cards['unpaid_bills'] ? __('Total outstanding').' '.money($cards['total_outstanding']) : 'All bills are paid' }}</span></span><i class="bi bi-chevron-right ms-auto text-muted"></i></a>
                @endcan
                @endif
            </div>
        </div>
        @if ($inventoryAlerts)
        <div class="card" id="dash-stock">
            <div class="card-header d-flex justify-content-between align-items-center"><span>{{ __('Stock alerts') }}</span><a href="{{ route('inventory.alerts') }}" class="small fw-semibold">{{ __('View') }}</a></div>
            <div class="card-body d-grid gap-2">
                @if ($inventoryAlerts['items'] === 0)
                    @include('partials.empty', ['icon' => 'bi-boxes', 'text' => __('No stock items yet. Add your first item to track quantity, low stock and expiry.')])
                    @if (Route::has('inventory.items.create') && $viewer->can('inventory.manage'))<a href="{{ route('inventory.items.create') }}" class="btn btn-sm btn-outline-primary">{{ __('Add an item') }}</a>@endif
                @else
                <a href="{{ route('inventory.alerts') }}" class="attn {{ $inventoryAlerts['attention'] ? 'warn' : 'ok' }}"><span class="n">{{ $inventoryAlerts['attention'] }}</span><span><strong class="d-block">{{ __('Items needing attention') }}</strong><span class="small text-muted">{{ $inventoryAlerts['attention'] ? __(':v1 low · :v2 expired · :v3 expiring soon', ['v1' => $inventoryAlerts['low'], 'v2' => $inventoryAlerts['expired'], 'v3' => $inventoryAlerts['expiring']]) : __('Stock levels and expiry dates are fine') }}</span></span><i class="bi bi-chevron-right ms-auto text-muted"></i></a>
                @if ($showMoney)<div class="small text-muted">{{ __(':v1 items in stock worth :v2', ['v1' => $inventoryAlerts['items'], 'v2' => money($inventoryAlerts['value'])]) }}</div>@endif
                @endif
            </div>
        </div>
        @endif
    </div>
    {{-- Today's patients --}}
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center"><span>{!! __('Today\'s patients') !!}</span><span class="small text-muted fw-normal">{{ __(':v1 seen', ['v1' => $cards['today_patients']]) }}</span></div>
            <div class="card-body">
                @forelse ($today_visits as $v)
                    <a href="{{ route('patients.show', $v->patient_id) }}" class="list-row">
                        <span class="d-flex align-items-center gap-3">
                            <span class="avatar avatar-tone-{{ $v->patient_id % 6 + 1 }}">{{ strtoupper(mb_substr($v->patient->name, 0, 1)) }}</span>
                            <span><strong class="d-block">{{ $v->patient->name }}</strong><span class="small text-muted">{{ $v->patient->uhid }} · {{ $v->doctor->name }}</span></span>
                        </span>
                        <span class="small text-muted d-none d-md-inline">{{ \Illuminate\Support\Str::limit($v->chief_complaint, 40) }}</span>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                @empty
                    @include('partials.empty', ['icon' => 'bi-people', 'text' => __('No patients seen yet today. Search for a patient or register a new one to begin.'), 'actionUrl' => $viewer->can('patients.manage') ? route('patients.create') : null, 'actionLabel' => __('Register patient')])
                @endforelse
            </div>
        </div>
    </div>
</div>

@if ($isAdmin)
<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>{{ __('Collection · last 30 days') }}</span>
                <span class="small text-muted fw-normal">{{ __('Total :v1', ['v1' => money($trendTotal)]) }}</span>
            </div>
            <div class="card-body">
                @if ($trendTotal > 0)
                    <div class="chart-box"><canvas id="chartCollection" role="img" aria-label="{{ __('Daily collection for the last 30 days') }}"></canvas></div>
                @else
                    @include('partials.empty', ['icon' => 'bi-graph-up', 'text' => __('No payments in the last 30 days yet. The chart appears once money is collected.')])
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>{{ __('By payment mode') }}</span>
                <span class="small text-muted fw-normal">{{ __('Last 30 days') }}</span>
            </div>
            <div class="card-body">
                @if ($modeTotal > 0)
                    <div class="chart-box"><canvas id="chartModes" role="img" aria-label="{{ __('Collection by payment mode') }}"></canvas></div>
                @else
                    @include('partials.empty', ['icon' => 'bi-pie-chart', 'text' => __('No payments to split by mode yet.')])
                @endif
            </div>
        </div>
    </div>
</div>
@endif

@can('appointments.view')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center"><span>{!! __('Today\'s appointments') !!}</span><a href="{{ route('appointments.index') }}" class="small fw-semibold">{{ __('All') }}</a></div>
    <div class="card-body">
        @forelse ($todays_appointments as $a)
            <div class="list-row">
                <span><strong>{{ $a->time_label }}</strong> · <a href="{{ route('patients.show', $a->patient_id) }}" class="fw-semibold">{{ $a->patient->name }}</a><br>
                    <span class="small text-muted">{{ $a->doctor->name }}@if ($a->reason) · {{ \Illuminate\Support\Str::limit($a->reason, 40) }}@endif</span></span>
                <span class="text-end">@include('appointments._status', ['appointment' => $a])</span>
            </div>
        @empty
            @include('partials.empty', ['icon' => 'bi-calendar-event', 'text' => __('No appointments today.')])
        @endforelse
    </div>
</div>
@endcan

<div class="row g-3">
    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center"><span>{!! __('Today\'s follow-ups') !!}</span>@can('followups.view')<a href="{{ route('follow-ups.index') }}" class="small fw-semibold">{{ __('All') }}</a>@endcan</div>
            <div class="card-body">
                @forelse ($todays_followups as $f)
                    <div class="list-row">
                        <span><a href="{{ route('patients.show', $f->patient_id) }}" class="fw-semibold">{{ $f->patient->name }}</a><br>
                            <span class="small text-muted">{{ $f->time_label ?? 'Any time' }} · {{ $f->doctor?->name ?? '—' }} · {{ \Illuminate\Support\Str::limit($f->reason, 28) }}</span></span>
                        <a href="{{ \App\Support\Whatsapp::link($f->patient->phone, \App\Support\Whatsapp::followUpReminder($f)) }}" target="_blank" rel="noopener" class="btn btn-sm btn-icon btn-outline-success" title="{{ __('WhatsApp reminder') }}"><i class="bi bi-whatsapp"></i></a>
                    </div>
                @empty
                    @include('partials.empty', ['icon' => 'bi-telephone', 'text' => __('No follow-ups scheduled for today.')])
                @endforelse
            </div>
        </div>
    </div>
    @if ($showMoney)
    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center"><span>{{ __('Overdue installments') }}</span>@can('emi.view')<a href="{{ route('emi-plans.dues') }}" class="small fw-semibold">{{ __('All') }}</a>@endcan</div>
            <div class="card-body">
                @forelse ($overdue_installments as $inst)
                    <div class="list-row">
                        <span><a href="{{ route('emi-plans.show', $inst->emi_plan_id) }}" class="fw-semibold">{{ $inst->plan->patient->name }}</a><br>
                            <span class="small text-danger">{{ __('#:v1 · due :v2 · :v3d overdue', ['v1' => $inst->installment_no, 'v2' => format_date($inst->due_date), 'v3' => (int) $inst->due_date->diffInDays(today(), true)]) }}</span></span>
                        <span class="text-end">{{ money($inst->balance) }}<br>
                            <a href="{{ \App\Support\Whatsapp::link($inst->plan->patient->phone, \App\Support\Whatsapp::emiReminder($inst)) }}" target="_blank" rel="noopener" class="small text-success fw-semibold"><i class="bi bi-whatsapp"></i> {{ __('Remind') }}</a></span>
                    </div>
                @empty
                    @include('partials.empty', ['icon' => 'bi-check2-circle', 'text' => __('No overdue installments. 🎉')])
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center"><span>{{ __('Recent bills') }}</span>@can('invoices.view')<a href="{{ route('invoices.index') }}" class="small fw-semibold">{{ __('All') }}</a>@endcan</div>
            <div class="card-body">
                @forelse ($recent_invoices as $inv)
                    <a href="{{ route('invoices.show', $inv) }}" class="list-row">
                        <span><strong>{{ $inv->invoice_number }}</strong><br><span class="small text-muted">{{ $inv->patient->name }} · {{ format_date($inv->invoice_date) }}</span></span>
                        <span class="text-end">{{ money($inv->grand_total) }}<br>@include('partials.invoice-status', ['status' => $inv->status])</span>
                    </a>
                @empty
                    @include('partials.empty', ['icon' => 'bi-receipt', 'text' => __('No invoices yet.'), 'actionUrl' => $viewer->can('invoices.create') ? route('invoices.create') : null, 'actionLabel' => __('Create a bill')])
                @endforelse
            </div>
        </div>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
const collection = @json($collection_30_days);
const modes = @json($collection_by_mode);
const inr = n => '₹' + Number(n).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const tok = (n, f) => getComputedStyle(document.documentElement).getPropertyValue(n).trim() || f;
const modeSlots = { 'Cash': ['--chart-1', '#0d9488'], 'UPI': ['--chart-2', '#2563eb'], 'Card': ['--chart-3', '#f59e0b'], 'Bank Transfer': ['--chart-4', '#7c3aed'], 'Cheque': ['--chart-5', '#64748b'] };
const modeColour = l => modeSlots[l] ? tok(modeSlots[l][0], modeSlots[l][1]) : '#94a3b8';
const fade = (c, a) => { const d = document.createElement('canvas').getContext('2d'); d.fillStyle = c; const h = d.fillStyle; if (h[0] !== '#') return h; const n = parseInt(h.slice(1), 16); return 'rgba(' + (n >> 16) + ',' + ((n >> 8) & 255) + ',' + (n & 255) + ',' + a + ')'; };
Chart.defaults.font.family = "'Inter', system-ui, sans-serif"; Chart.defaults.color = '#64748b';

$('.js-focus-search').on('click', e => { e.preventDefault(); window.openGlobalSearch && window.openGlobalSearch(); });

const lineEl = document.getElementById('chartCollection');
if (lineEl) {
    const ctx = lineEl.getContext('2d');
    const grad = ctx.createLinearGradient(0, 0, 0, 280); grad.addColorStop(0, fade(tok('--chart-1', '#0d9488'), .22)); grad.addColorStop(1, fade(tok('--chart-1', '#0d9488'), 0));
    window.collectionChart = new Chart(lineEl, {
        type: 'line',
        data: { labels: collection.labels, datasets: [{ label: 'Collected', data: collection.data, borderColor: tok('--chart-1', '#0d9488'), backgroundColor: grad, fill: true, tension: .3, borderWidth: 2.5, pointRadius: 0, pointHoverRadius: 5, pointHoverBackgroundColor: '#0d9488' }] },
        options: {
            maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
            plugins: { legend: { display: false }, tooltip: { backgroundColor: '#0f172a', padding: 10, cornerRadius: 8, callbacks: { title: c => c[0].label, label: c => inr(c.parsed.y) } } },
            scales: { y: { beginAtZero: true, min: 0, grid: { color: '#eef2f6' }, border: { display: false }, ticks: { callback: v => '₹' + v.toLocaleString('en-IN') } }, x: { grid: { display: false }, ticks: { maxTicksLimit: 8 } } },
        },
    });
}
const pieEl = document.getElementById('chartModes');
if (pieEl) {
    const sum = modes.data.reduce((a, b) => a + b, 0);
    window.modeChart = new Chart(pieEl, {
        type: 'doughnut',
        data: { labels: modes.labels, datasets: [{ data: modes.data, backgroundColor: modes.labels.map(modeColour), borderWidth: 3, borderColor: '#fff', hoverOffset: 4 }] },
        options: {
            maintainAspectRatio: false, cutout: '66%',
            plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 16 } },
                tooltip: { backgroundColor: '#0f172a', padding: 10, cornerRadius: 8, callbacks: { label: c => ' ' + c.label + ': ' + inr(c.parsed) + ' (' + Math.round(c.parsed / sum * 100) + '%)' } } },
        },
    });
}

function updateDashboardCharts(themeData) {
    const isDark = themeData ? themeData.isDark : document.documentElement.getAttribute('data-bs-theme') === 'dark';
    const computed = getComputedStyle(document.documentElement);
    const lineSoft = computed.getPropertyValue('--line-soft').trim() || (isDark ? 'rgba(255,255,255,0.06)' : '#eef2f6');
    const ink500 = computed.getPropertyValue('--ink-500').trim() || '#64748b';
    const surface = computed.getPropertyValue('--surface').trim() || (isDark ? '#121826' : '#ffffff');
    const tooltipBg = isDark ? '#1e293b' : '#0f172a';

    Chart.defaults.color = ink500;

    if (window.collectionChart) {
        const c1 = tok('--chart-1', '#0d9488'), g = window.collectionChart.ctx.createLinearGradient(0, 0, 0, 280);
        g.addColorStop(0, fade(c1, .22)); g.addColorStop(1, fade(c1, 0));
        window.collectionChart.data.datasets[0].borderColor = c1; window.collectionChart.data.datasets[0].backgroundColor = g;
        window.collectionChart.options.scales.y.grid.color = lineSoft;
        window.collectionChart.options.plugins.tooltip.backgroundColor = tooltipBg;
        window.collectionChart.update();
    }
    if (window.modeChart) {
        window.modeChart.data.datasets[0].backgroundColor = window.modeChart.data.labels.map(modeColour);
        window.modeChart.data.datasets[0].borderColor = surface;
        window.modeChart.options.plugins.tooltip.backgroundColor = tooltipBg;
        window.modeChart.update();
    }
}

window.addEventListener('clinic-theme-changed', function (e) {
    updateDashboardCharts(e.detail);
});
updateDashboardCharts();
</script>
@endpush
