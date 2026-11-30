@extends('layouts.app')
@section('title', __('Pharmacy'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Clinical') }}</li><li class="breadcrumb-item active">{{ __('Pharmacy') }}</li>@endsection

@section('content')
<form method="GET" class="row g-2 mb-3 align-items-end">
    <div class="col-12 col-md-5"><label class="form-label" for="ph-q">{{ __('Patient') }}</label><input id="ph-q" name="q" value="{{ $q }}" class="form-control" placeholder="{{ __('Name, UHID or phone') }}"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="ph-show">{{ __('Show') }}</label><select id="ph-show" name="show" class="form-select"><option value="pending" @selected($show === 'pending')>{{ __('Still to dispense') }}</option><option value="all" @selected($show === 'all')>{{ __('All finalized') }}</option></select></div>
    <div class="col-6 col-md-2"><button class="btn btn-primary w-100">{{ __('Filter') }}</button></div>
</form>
<div class="card">
    @if ($rows->isEmpty())
        <div class="card-body">@include('partials.empty', ['icon' => 'bi-capsule-pill', 'text' => __('No finalized prescriptions are waiting to be dispensed.')])</div>
    @else
        <div class="table-responsive ph-stack"><table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>{{ __('Patient') }}</th><th>{{ __('Prescribed') }}</th><th>{{ __('Doctor') }}</th><th class="text-end">{{ __('Left to dispense') }}</th><th></th></tr></thead>
            <tbody>@foreach ($rows as $rx)
                <tr>
                    <td class="ph-name"><strong>{{ $rx->patient?->name }}</strong><div class="small text-muted">{{ $rx->patient?->uhid }}</div></td>
                    <td data-label="{{ __('Prescribed') }}">{{ format_date($rx->prescribed_on) }}@if ($rx->version > 1)<div class="small text-muted">{{ __('version :v1', ['v1' => $rx->version]) }}</div>@endif</td>
                    <td data-label="{{ __('Doctor') }}">{{ $rx->doctor?->name ?? '—' }}</td>
                    <td class="text-end" data-label="{{ __('Status') }}">
                        @if ($rx->pharmacy_remaining > 0)<span class="badge bg-warning text-dark">{{ $rx->pharmacy_dispensed > 0 ? __('Partly dispensed') : __('Not dispensed') }}</span>
                        @else<span class="badge bg-success">{{ __('Dispensed') }}</span>@endif
                    </td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('pharmacy.show', $rx) }}">{{ __('Open') }}</a></td>
                </tr>
            @endforeach</tbody></table></div>
        <div class="card-footer">{{ $rows->links() }}</div>
    @endif
</div>
@endsection
