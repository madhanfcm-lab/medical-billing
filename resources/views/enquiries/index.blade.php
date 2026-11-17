@extends('layouts.app')
@section('title', __('Enquiries'))
@section('subtitle', __('People asking about treatment: from the website, the phone, WhatsApp or the front desk.'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Enquiries') }}</li>@endsection
@section('actions')
    @can('enquiries.manage')<a href="{{ route('enquiries.create') }}" data-modal-form class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('Log an enquiry') }}</a>@endcan
@endsection

@section('content')
<ul class="nav nav-pills mb-3" id="tabs">
    @foreach (['new' => 'New', 'contacted' => 'Contacted', 'booked' => 'Booked', 'closed' => 'Closed', 'all' => 'All'] as $key => $label)
        <li class="nav-item"><button type="button" class="nav-link @if ($tab === $key) active @endif" data-tab="{{ $key }}">{{ $label }}@if ($key !== 'all')<span class="badge {{ $key === 'new' && ($counts['new'] ?? 0) > 0 ? 'bg-danger' : 'bg-secondary' }} ms-1">{{ $counts[$key] ?? 0 }}</span>@endif</button></li>
    @endforeach
</ul>

<div class="card mb-3"><div class="card-body row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small mb-1">{{ __('Came in by') }}</label>
        <select id="fSource" class="form-select form-select-sm"><option value="">{{ __('Anywhere') }}</option>@foreach ($sources as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small mb-1">{{ __('For branch') }}</label>
        <select id="fBranch" class="form-select form-select-sm"><option value="">{{ __('All branches') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('From') }}</label><input type="date" id="fFrom" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1">{{ __('To') }}</label><input type="date" id="fTo" class="form-control form-control-sm"></div>
    <div class="col-auto"><button class="btn btn-sm btn-light" id="fReset">{{ __('Reset') }}</button></div>
</div></div>

<div class="card"><div class="card-body">
    <table id="dt" class="table table-hover align-middle w-100">
        <thead><tr><th>{{ __('Received') }}</th><th>{{ __('Who') }}</th><th>{{ __('Interested in') }}</th><th>{{ __('Branch') }}</th><th>{{ __('Via') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
    </table>
</div></div>
@endsection

@push('scripts')
<script>
let tab = @json($tab);
const empty = { new: 'No new enquiries. 🎉', contacted: 'Nobody is waiting for an appointment.', booked: 'None yet.', closed: 'None closed.', all: 'No enquiries yet.' };
const table = $('#dt').DataTable({
    processing: true, serverSide: true, order: [[0, 'desc']],
    ajax: { url: @json(route('enquiries.index')), data: d => { d.tab = tab; d.source = $('#fSource').val(); d.branch = $('#fBranch').val(); d.from = $('#fFrom').val(); d.to = $('#fTo').val(); } },
    columns: [{ data: 'received', searchable: false }, { data: 'who' }, { data: 'interest' }, { data: 'branch', orderable: false, searchable: false },
        { data: 'source', orderable: false, searchable: false }, { data: 'status', orderable: false, searchable: false }, { data: 'actions', orderable: false, searchable: false, className: 'text-end text-nowrap' }],
    language: { emptyTable: empty[tab], searchPlaceholder: 'Name, phone or treatment' }
});
$('#tabs').on('click', '[data-tab]', function () {
    tab = $(this).data('tab'); $('#tabs .nav-link').removeClass('active'); $(this).addClass('active');
    table.settings()[0].oLanguage.sEmptyTable = empty[tab]; table.ajax.reload(); history.replaceState(null, '', '?tab=' + tab);
});
$('#fSource, #fBranch, #fFrom, #fTo').on('change', () => table.ajax.reload());
$('#fReset').on('click', () => { $('#fSource, #fBranch, #fFrom, #fTo').val(''); table.ajax.reload(); });
</script>
@endpush
