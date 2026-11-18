@extends('layouts.app')
@section('title', 'Therapy plans')
@section('subtitle', __('Physiotherapy plans and their session progress'))
@section('breadcrumbs')
    <li class="breadcrumb-item active">{{ __('Therapy plans') }}</li>
@endsection

@section('content')
<form method="GET" class="card card-body mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-5"><label class="form-label mb-1" for="tp-q">{{ __('Patient') }}</label>
            <input type="search" id="tp-q" name="q" value="{{ request('q') }}" class="form-control" placeholder="{{ __('Name, phone or ID') }}"></div>
        <div class="col-md-3"><label class="form-label mb-1" for="tp-status">{{ __('Status') }}</label>
            <select id="tp-status" name="status" class="form-select"><option value="">{{ __('All') }}</option>
                @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
        <div class="col-md-4 d-flex gap-2"><button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i>{{ __('Filter') }}</button>
            <a href="{{ route('therapy.plans.index') }}" class="btn btn-outline-secondary">{{ __('Reset') }}</a></div>
    </div>
</form>
<div class="card"><div class="card-body p-0">
    @if ($plans->isEmpty())
        @include('partials.empty', ['icon' => 'bi-activity', 'text' => __('No therapy plans yet. Create one from a physiotherapy consultation.')])
    @else
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>{{ __('Patient') }}</th><th>{{ __('Plan') }}</th><th>{{ __('Doctor') }}</th><th>{{ __('Sessions') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
            @foreach ($plans as $p)
                <tr>
                    <td>{{ $p->patient->name }}<div class="small text-muted">{{ $p->patient->uhid }}</div></td>
                    <td>{{ $p->title }}<div class="small text-muted">{{ __('from :v1', ['v1' => format_date($p->start_date)]) }}</div></td>
                    <td>{{ $p->doctor?->name ?? '—' }}</td>
                    <td>{{ $p->sessions_count }} / {{ $p->planned_sessions }}</td>
                    <td><span class="badge {{ $p->status->badge() }}">{{ $p->status->label() }}</span></td>
                    <td class="text-end"><a href="{{ route('therapy.plans.show', [$p->patient_id, $p]) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Open') }}"><i class="bi bi-eye"></i></a></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="p-3">{{ $plans->links() }}</div>
    @endif
</div></div>
@endsection
