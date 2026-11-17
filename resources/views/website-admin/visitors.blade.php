@extends('layouts.app')
@section('title', __('Website visitors'))
@section('subtitle', __('Who looked at your public website, and when. No cookies, and full IP addresses are never kept.'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('website.content') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item active">{{ __('Visitors') }}</li>@endsection

@section('content')
@include('website-admin._tabs')
<form method="GET" class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small mb-1">{{ __('Period') }}</label>
        <select name="range" id="range" class="form-select form-select-sm" onchange="this.form.submit()">
            @foreach (['today' => 'Today', '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', 'custom' => 'Choose dates'] as $v => $l)<option value="{{ $v }}" @selected($range === (string) $v)>{{ $l }}</option>@endforeach
        </select></div>
    @if ($range === 'custom')
        <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('From') }}</label><input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm"></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('To') }}</label><input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm"></div>
        <div class="col-auto"><button class="btn btn-sm btn-primary">{{ __('Show') }}</button></div>
    @endif
    <div class="col text-md-end small text-muted">{{ format_date($from) }} to {{ format_date($to) }}</div>
</div></form>

<div class="row g-3 mb-3">
    @foreach ([['Page views', $summary['views'], 'bi-eye'], ['Visitors', $summary['visitors'], 'bi-people'], ['Enquiries sent', $summary['enquiries'], 'bi-chat-left-text'], ['Phone taps', $summary['calls'], 'bi-telephone'], ['WhatsApp taps', $summary['whatsapp'], 'bi-whatsapp'], ['Direction taps', $summary['directions'], 'bi-sign-turn-right']] as [$l, $n, $i])
        <div class="col-6 col-md-4 col-xl-2"><div class="card h-100"><div class="card-body"><div class="text-muted small"><i class="bi {{ $i }} me-1"></i>{{ $l }}</div><div class="fs-3 fw-bold">{{ number_format($n) }}</div></div></div></div>
    @endforeach
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-8"><div class="card h-100"><div class="card-header">{{ __('Visits per day') }}</div><div class="card-body"><div style="position:relative;height:260px"><canvas id="visitsChart"></canvas></div></div></div></div>
    <div class="col-lg-4"><div class="card h-100"><div class="card-header">{{ __('Where they came from') }}</div><ul class="list-group list-group-flush">
        @forelse ($sources as $s)<li class="list-group-item d-flex justify-content-between"><span>{{ ucfirst($s->label) }}</span><b>{{ $s->n }}</b></li>@empty<li class="list-group-item text-muted">{{ __('No visits in this period.') }}</li>@endforelse
    </ul></div></div>
</div>
<div class="row g-3 mb-3">
    <div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-header">{{ __('Most viewed pages') }}</div><ul class="list-group list-group-flush">@forelse ($pages as $p)<li class="list-group-item d-flex justify-content-between gap-2"><span class="text-truncate">{{ $p->label }}</span><b>{{ $p->n }}</b></li>@empty<li class="list-group-item text-muted">{{ __('Nothing yet.') }}</li>@endforelse</ul></div></div>
    <div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-header">{{ __('Devices') }}</div><ul class="list-group list-group-flush">@forelse ($devices as $d)<li class="list-group-item d-flex justify-content-between"><span>{{ ucfirst($d->label) }}</span><b>{{ $d->n }}</b></li>@empty<li class="list-group-item text-muted">{{ __('Nothing yet.') }}</li>@endforelse</ul></div></div>
    <div class="col-xl-4"><div class="card h-100"><div class="card-header">{{ __('Search engine crawlers (:v1 visits)', ['v1' => $summary['crawler_hits']]) }}</div><ul class="list-group list-group-flush">@forelse ($crawlers as $c)<li class="list-group-item d-flex justify-content-between"><span>{{ $c->label }}</span><b>{{ $c->n }}</b></li>@empty<li class="list-group-item text-muted">{{ __('None yet. Google usually visits within a few days of the site going live.') }}</li>@endforelse</ul></div></div>
</div>

<div class="card"><div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span>{{ __('Visit log (newest first)') }}</span>
    <div class="d-flex flex-wrap gap-2">
        <select id="fSource" class="form-select form-select-sm w-auto"><option value="">{{ __('Any source') }}</option>@foreach (['direct', 'google', 'maps', 'social', 'whatsapp', 'other'] as $s)<option value="{{ $s }}">{{ ucfirst($s) }}</option>@endforeach</select>
        <select id="fDevice" class="form-select form-select-sm w-auto"><option value="">{{ __('Any device') }}</option>@foreach (['mobile', 'desktop', 'tablet'] as $d)<option value="{{ $d }}">{{ ucfirst($d) }}</option>@endforeach</select>
        <div class="form-check form-switch mb-0 align-self-center"><input class="form-check-input" type="checkbox" id="fBots"><label class="form-check-label small" for="fBots">{{ __('Show crawlers') }}</label></div>
        <div class="form-check form-switch mb-0 align-self-center"><input class="form-check-input" type="checkbox" id="fStaff"><label class="form-check-label small" for="fStaff">{{ __('Include staff visits') }}</label></div>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="fRefresh"><i class="bi bi-arrow-clockwise me-1"></i>{{ __('Refresh') }}</button>
    </div>
</div><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100"><thead><tr><th>{{ __('Time') }}</th><th>{{ __('Page') }}</th><th>{{ __('From') }}</th><th>{{ __('Using') }}</th><th>{{ __('Visitor') }}</th></tr></thead></table>
</div></div>
@endsection

@push('scripts')
<script>
const table = $('#dt').DataTable({
    processing: true, serverSide: true, order: [[0, 'desc']],
    ajax: { url: @json(route('website.visitors')), data: d => { d.range = @json($range); d.from = @json($from); d.to = @json($to); d.source = $('#fSource').val(); d.device = $('#fDevice').val(); d.bots = $('#fBots').is(':checked') ? 1 : 0; d.staff = $('#fStaff').is(':checked') ? 1 : 0; } },
    columns: [{ data: 'visited_at', searchable: false }, { data: 'path' }, { data: 'from' }, { data: 'using', searchable: false }, { data: 'visitor', searchable: false }],
    language: { emptyTable: 'No visits in this period yet.', searchPlaceholder: 'Page or source' }
});
$('#fSource, #fDevice, #fBots, #fStaff').on('change', () => table.ajax.reload());
$('#fRefresh').on('click', () => table.ajax.reload(null, false));
setInterval(() => { if (!document.hidden) table.ajax.reload(null, false); }, 30000);   // new visits appear by themselves
@php $d = $daily; @endphp
new Chart(document.getElementById('visitsChart'), {
    type: 'line',
    data: { labels: @json($d['labels']), datasets: [
        { label: 'Page views', data: @json($d['views']), borderColor: '#1b4b86', backgroundColor: 'rgba(27,75,134,.1)', fill: true, tension: .3 },
        { label: 'Visitors', data: @json($d['visitors']), borderColor: '#0d9488', tension: .3 } ] },
    options: { maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
});
</script>
@endpush
