@extends('layouts.app')
@section('title', __('Results (before and after)'))
@section('subtitle', __('Shown as a slider on the home page, only with the patient\'s written consent.'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('website.content') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item active">{{ __('Results') }}</li>@endsection
@section('actions')<a href="{{ route('website.cases.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('Add a result') }}</a>@endsection

@section('content')
@include('website-admin._tabs')
@if ($cases->isEmpty())
    <div class="card"><div class="card-body text-center py-5"><i class="bi bi-emoji-smile fs-1 text-muted"></i><h5 class="mt-2">{{ __('No results yet') }}</h5>
        <p class="text-muted mb-3">{!! __('Add two or three real before-and-after photos (with the patient\'s written consent). Until you do, the home page shows no before/after section.') !!}</p>
        <a href="{{ route('website.cases.create') }}" class="btn btn-primary">{{ __('Add the first one') }}</a></div></div>
@else
    <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>{{ __('Result') }}</th><th>{{ __('Photos') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead><tbody>
        @foreach ($cases as $c)
            <tr><td><a href="{{ route('website.cases.edit', $c) }}" class="fw-semibold">{{ $c->title }}</a><div class="small text-muted">{{ $c->treatment }}</div></td>
                <td><img src="{{ \App\Support\SiteImages::url($c->before_path) }}" alt="" style="height:44px;border-radius:6px"> <img src="{{ \App\Support\SiteImages::url($c->after_path) }}" alt="" style="height:44px;border-radius:6px"></td>
                <td>@include('partials.active-badge', ['active' => $c->is_active])</td>
                <td class="text-end text-nowrap"><a href="{{ route('website.cases.edit', $c) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
                    <form method="POST" action="{{ route('website.cases.destroy', $c) }}" class="d-inline" onsubmit="return confirm('Remove this result?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td></tr>
        @endforeach</tbody></table></div></div>
@endif
@endsection
