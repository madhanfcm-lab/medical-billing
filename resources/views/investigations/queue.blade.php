@extends('layouts.app')
@section('title', __('Investigations'))
@section('subtitle', __('Tests requested for patients of this branch. Results are recorded here by the clinic\'s own staff: there is no outside laboratory link.'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Clinical') }}</li><li class="breadcrumb-item active">{{ __('Investigations') }}</li>@endsection

@section('content')
<form method="GET" class="row g-2 mb-3 align-items-end">
    <div class="col-12 col-md-4"><label class="form-label" for="iq">{{ __('Patient') }}</label><input id="iq" name="q" value="{{ $q }}" class="form-control" placeholder="{{ __('Name, UHID or phone') }}"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="ist">{{ __('Status') }}</label><select id="ist" name="status" class="form-select"><option value="open" @selected($status === 'open')>{{ __('Still to do') }}</option>@foreach ($statuses as $s)<option value="{{ $s->value }}" @selected($status === $s->value)>{{ $s->label() }}</option>@endforeach<option value="all" @selected($status === 'all')>{{ __('All') }}</option></select></div>
    <div class="col-6 col-md-3"><label class="form-label" for="ica">{{ __('Type') }}</label><select id="ica" name="category" class="form-select"><option value="">{{ __('All') }}</option>@foreach ($categories as $k => $l)<option value="{{ $k }}" @selected($category === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-12 col-md-2"><button class="btn btn-primary w-100">{{ __('Filter') }}</button></div>
</form>
<div class="card">
    @if ($items->isEmpty())
        <div class="card-body">@include('partials.empty', ['icon' => 'bi-clipboard2-pulse', 'text' => __('No tests match.')])</div>
    @else
        <div class="table-responsive ph-stack"><table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>{{ __('Patient') }}</th><th>{{ __('Test') }}</th><th>{{ __('Requested') }}</th><th>{{ __('Doctor') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>@foreach ($items as $i)
                <tr>
                    <td class="ph-name"><strong>{{ $i->request->patient?->name }}</strong><div class="small text-muted">{{ $i->request->patient?->uhid }}</div></td>
                    <td data-label="{{ __('Test') }}">{{ $i->name }}<div class="small text-muted">{{ $i->category->label() }}</div></td>
                    <td data-label="{{ __('Requested') }}">{{ format_date($i->request->requested_on) }}</td>
                    <td data-label="{{ __('Doctor') }}">{{ $i->request->doctor->name }}</td>
                    <td data-label="{{ __('Status') }}"><span class="badge {{ $i->status->badge() }}">{{ $i->status->label() }}</span>@if ($i->result_flag && $i->result_flag !== 'normal') <span class="badge bg-danger">{{ __(\App\Models\InvestigationItem::FLAGS[$i->result_flag] ?? $i->result_flag) }}</span>@endif</td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('investigations.patient', $i->request->patient_id) }}">{{ __('Open') }}</a></td>
                </tr>
            @endforeach</tbody></table></div>
        <div class="card-footer">{{ $items->links() }}</div>
    @endif
</div>
@endsection
