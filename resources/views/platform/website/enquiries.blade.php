@extends('layouts.app')
@section('title', __('Website enquiries'))
@section('subtitle', __('Everything sent through the company website: contact, demo, pricing and product enquiries. Never shown publicly.'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('platform.organizations.index') }}">{{ __('Customers') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Website enquiries') }}</li>
@endsection

@section('content')
@include('platform.website._nav')
<div class="row g-3 mb-3">
    @foreach (\App\Models\SiteEnquiry::STATUSES as $key => $label)
        <div class="col-6 col-md"><a class="text-decoration-none" href="{{ route('platform.site-enquiries.index', ['status' => $key]) }}"><div class="card mini-stat h-100"><div class="stat-label">{{ __($label) }}</div><div class="v">{{ $counts[$key] ?? 0 }}</div></div></a></div>
    @endforeach
</div>

<div class="card mb-3"><div class="card-body">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-4"><label class="form-label small" for="q">{{ __('Search') }}</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="{{ __('Name, email, phone, organisation, message…') }}"></div>
        <div class="col-md-2"><label class="form-label small" for="status">{{ __('Status') }}</label><select id="status" name="status" class="form-select"><option value="">{{ __('All') }}</option>@foreach (\App\Models\SiteEnquiry::STATUSES as $k => $l)<option value="{{ $k }}" @selected(($filters['status'] ?? '') === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label small" for="type">{{ __('Type') }}</label><select id="type" name="type" class="form-select"><option value="">{{ __('All') }}</option>@foreach (\App\Models\SiteEnquiry::TYPES as $k => $l)<option value="{{ $k }}" @selected(($filters['type'] ?? '') === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <div class="col-md-3 d-flex gap-2 flex-wrap"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="followup" value="due" id="fu" @checked(($filters['followup'] ?? '') === 'due')><label class="form-check-label small" for="fu">{{ __('Follow-up due') }}</label></div><button class="btn btn-primary ms-auto">{{ __('Filter') }}</button><a href="{{ route('platform.site-enquiries.index') }}" class="btn btn-outline-secondary">{{ __('Reset') }}</a></div>
    </form>
    <div class="mt-2"><a class="btn btn-sm btn-outline-secondary" href="{{ route('platform.site-enquiries.export', $filters) }}"><i class="bi bi-download me-1"></i>{{ __('Export these enquiries (CSV)') }}</a></div>
</div></div>

<div class="card"><div class="card-body">
    @if ($rows->isEmpty())
        <p class="text-muted mb-0">{{ __('No enquiries match.') }}</p>
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle w-100">
                <thead><tr><th>{{ __('Received') }}</th><th>{{ __('Type') }}</th><th>{{ __('From') }}</th><th>{{ __('About') }}</th><th>{{ __('Status') }}</th><th>{{ __('Follow-up') }}</th><th class="text-end">{{ __('Open') }}</th></tr></thead>
                <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td class="text-nowrap">{{ format_datetime($r->created_at) }}</td>
                        <td><span class="badge text-bg-light border">{{ $r->typeLabel() }}</span></td>
                        <td><strong>{{ $r->name }}</strong>@if ($r->organization)<br><span class="text-muted small">{{ $r->organization }}@if ($r->clinic_type) · {{ $r->clinic_type }}@endif</span>@endif<br><a class="small" href="mailto:{{ $r->email }}">{{ $r->email }}</a>@if ($r->phone)<br><span class="small text-muted">{{ $r->phone }}</span>@endif</td>
                        <td style="min-width:12rem">{{ $r->subject ?: ($r->product ?: '—') }}@if ($r->plan)<br><span class="small text-muted">{{ __('Plan') }}: {{ $r->plan }}</span>@endif</td>
                        <td><span class="badge bg-{{ ['new' => 'primary', 'contacted' => 'info', 'qualified' => 'warning', 'converted' => 'success', 'closed' => 'secondary'][$r->status] ?? 'secondary' }}">{{ $r->statusLabel() }}</span></td>
                        <td class="text-nowrap">@if ($r->follow_up_on)<span class="@if ($r->follow_up_on->isPast() && ! in_array($r->status, ['converted', 'closed'])) text-danger @endif">{{ format_date($r->follow_up_on) }}</span>@else — @endif</td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('platform.site-enquiries.show', $r) }}">{{ __('View') }}</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $rows->links() }}
    @endif
</div></div>
@endsection
