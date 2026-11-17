@extends('layouts.app')
@section('title', __('Website treatments'))
@section('subtitle', __('Each active treatment gets its own page on your website.'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('website.content') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item active">{{ __('Treatments') }}</li>@endsection
@section('actions')<a href="{{ route('website.treatments.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('New treatment') }}</a>@endsection

@section('content')
@include('website-admin._tabs')
@if ($treatments->isEmpty())
    <div class="card"><div class="card-body text-center py-5">
        <i class="bi bi-list-stars fs-1 text-muted"></i>
        <h5 class="mt-2">{{ __('No treatment pages of your own yet') }}</h5>
        <p class="text-muted mb-3">{{ __('Until you add some, the website shows :v1 standard treatments with general wording. Copy them in to edit them to match your clinic, or add your own from scratch.', ['v1' => $starters]) }}</p>
        <form method="POST" action="{{ route('website.treatments.load-starters') }}" class="d-inline">@csrf<button class="btn btn-primary"><i class="bi bi-magic me-1"></i>{{ __('Add the :v1 standard treatments to edit', ['v1' => $starters]) }}</button></form>
    </div></div>
@else
    <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th style="width:70px">{{ __('Order') }}</th><th>{{ __('Treatment') }}</th><th>{{ __('Address') }}</th><th>{{ __('Photo') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
        <tbody>
        @foreach ($treatments as $t)
            <tr><td>{{ $t->sort_order }}</td>
                <td><a href="{{ route('website.treatments.edit', $t) }}" class="fw-semibold"><i class="bi {{ $t->icon }} me-1"></i>{{ $t->title }}</a><div class="small text-muted">{{ \Illuminate\Support\Str::limit($t->summary, 90) }}</div></td>
                <td class="small text-muted">{{ __('/treatments/:v1', ['v1' => $t->slug]) }}</td>
                <td>@if ($t->image_path)<img src="{{ \App\Support\SiteImages::url($t->image_path) }}" alt="" style="height:38px;border-radius:6px">@else<span class="text-muted small">{{ __('none') }}</span>@endif</td>
                <td>@include('partials.active-badge', ['active' => $t->is_active])</td>
                <td class="text-end text-nowrap">
                    <a href="{{ route('website.treatments.edit', $t) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Edit') }}"><i class="bi bi-pencil"></i></a>
                    <form method="POST" action="{{ route('website.treatments.destroy', $t) }}" class="d-inline" onsubmit="return confirm('Remove “{{ $t->title }}” from the website?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" title="{{ __('Remove') }}"><i class="bi bi-trash"></i></button></form>
                </td></tr>
        @endforeach
        </tbody></table></div></div>
@endif
@endsection
