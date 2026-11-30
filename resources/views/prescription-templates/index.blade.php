@extends('layouts.app')
@section('title', __('Prescription templates'))
@section('subtitle', __('Saved prescriptions you can start from in one tap. Create one from the prescription form. A template never contains a patient.'))
@section('breadcrumbs')<li class="breadcrumb-item">{{ __('Clinical') }}</li><li class="breadcrumb-item active">{{ __('Prescription templates') }}</li>@endsection

@section('content')
<div class="card"><div class="card-body">
@if ($templates->isEmpty())
    @include('partials.empty', ['icon' => 'bi-bookmark-star', 'text' => __('No templates yet. When you write a prescription, type a name in "Also save these medicines as a template" and it will appear here.')])
@else
    <div class="table-responsive ph-stack"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>{{ __('Template') }}</th><th>{{ __('Medicines') }}</th><th>{{ __('Owner') }}</th><th>{{ __('Sharing') }}</th><th></th></tr></thead>
        <tbody>@foreach ($templates as $t)
            @php $mine = (int) $t->user_id === (int) auth()->id() || auth()->user()->hasRole('admin'); @endphp
            <tr>
                <td class="ph-name"><strong>{{ $t->name }}</strong>@if ($t->diagnosis)<div class="small text-muted">{{ \Illuminate\Support\Str::limit($t->diagnosis, 80) }}</div>@endif</td>
                <td data-label="{{ __('Medicines') }}" class="small">{{ collect($t->items)->pluck('drug')->filter()->implode(', ') ?: '—' }}</td>
                <td data-label="{{ __('Owner') }}">{{ $t->owner?->name ?? '—' }}</td>
                <td data-label="{{ __('Sharing') }}"><span class="badge {{ $t->shared ? 'bg-success' : 'bg-secondary' }}">{{ $t->shared ? __('Shared with the clinic') : __('Only me') }}</span></td>
                <td class="text-end text-nowrap">
                    @if ($mine)
                        <form method="POST" action="{{ route('prescription-templates.share', $t) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $t->shared ? __('Make private') : __('Share') }}</button></form>
                        <button class="btn btn-sm btn-outline-danger js-action" type="button" data-url="{{ route('prescription-templates.destroy', $t) }}" data-method="DELETE" data-title="{{ __('Delete this template?') }}" data-text="{{ __('Prescriptions already written from it are not affected.') }}" data-confirm="{{ __('Yes, delete') }}"><i class="bi bi-trash"></i></button>
                    @endif
                </td>
            </tr>
        @endforeach</tbody></table></div>
@endif
</div></div>
@endsection
