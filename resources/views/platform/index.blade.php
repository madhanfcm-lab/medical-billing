@extends('layouts.app')
@section('title', __('Customers'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Customers') }}</li>@endsection
@section('actions')<a href="{{ route('platform.organizations.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('New customer') }}</a>@endsection

@section('content')
@include('platform._review-banner')
@if ($summary['setup_pending'] > 0)
    <div class="alert alert-info" role="alert"><i class="bi bi-info-circle me-1"></i>{{ __('The starter clinic created by the installation is still empty ("Setup pending"). It is not counted as a customer. Press "Set up" to turn it into a real clinic.') }}</div>
@endif
<div class="row g-3 mb-3">
    @foreach ([
        ['Customers', $summary['customers'], $summary['trial'].' on trial · '.$summary['suspended'].' suspended', ''],
        ['Active branches', $summary['branches'], 'what customers are paying for', ''],
        ['Monthly revenue', money($summary['mrr']), 'branches × price, paying customers', ''],
        ['Collected this month', money($summary['collected']), 'payments recorded', 'text-success'],
        ['Overdue', $summary['due_count'], $summary['due_count'] ? money($summary['due_amount']).' a month at stake' : 'everyone is paid up', $summary['due_count'] ? 'text-danger' : ''],
    ] as [$label, $value, $hint, $cls])
        <div class="col-6 col-md-4 col-xl"><div class="card mini-stat h-100"><div class="stat-label">{{ $label }}</div><div class="v {{ $cls }}">{{ $value }}</div><div class="small text-muted">{{ $hint }}</div></div></div>
    @endforeach
</div>

<ul class="nav nav-pills mb-3" id="tabs">
    @foreach (['all' => 'All', 'due' => 'Overdue', 'trial' => 'On trial', 'suspended' => 'Suspended'] as $key => $label)
        <li class="nav-item"><button type="button" class="nav-link @if ($filter === $key) active @endif" data-filter="{{ $key }}">{{ $label }}</button></li>
    @endforeach
</ul>
<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Clinic') }}</th><th>{{ __('Branches') }}</th><th>{{ __('Subscription') }}</th><th>{{ __('Usage') }}</th><th>{{ __('Last sign-in') }}</th><th class="text-end">{{ __('Open') }}</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
let filter = @json($filter);
const table = $('#dt').DataTable({
    processing: true, serverSide: true, order: [[2, 'asc']],
    ajax: { url: @json(route('platform.organizations.index')), data: d => { d.filter = filter; } },
    columns: [{ data: 'name' }, { data: 'branches', searchable: false }, { data: 'plan', searchable: false }, { data: 'usage', searchable: false },
        { data: 'last_seen', searchable: false }, { data: 'actions', orderable: false, searchable: false, className: 'text-end' }],
    language: { emptyTable: 'No customers here.', searchPlaceholder: 'Clinic name' }
});
$('#tabs').on('click', '[data-filter]', function () {
    filter = $(this).data('filter');
    $('#tabs .nav-link').removeClass('active'); $(this).addClass('active');
    table.ajax.reload(); history.replaceState(null, '', '?filter=' + filter);
});
</script>
@endpush
