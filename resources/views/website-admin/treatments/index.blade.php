@extends('layouts.app')
@section('title', 'Website treatments')
@section('subtitle', 'Each active treatment gets its own page on your website.')
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('website.content') }}">Website</a></li><li class="breadcrumb-item active">Treatments</li>@endsection
@section('actions')<a href="{{ route('website.treatments.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>New treatment</a>@endsection

@section('content')
@include('website-admin._tabs')
@if ($treatments->isEmpty())
    <div class="card"><div class="card-body text-center py-5">
        <i class="bi bi-list-stars fs-1 text-muted"></i>
        <h5 class="mt-2">No treatment pages of your own yet</h5>
        <p class="text-muted mb-3">Until you add some, the website shows {{ $starters }} standard treatments with general wording. Copy them in to edit them to match your clinic, or add your own from scratch.</p>
        <form method="POST" action="{{ route('website.treatments.load-starters') }}" class="d-inline">@csrf<button class="btn btn-primary"><i class="bi bi-magic me-1"></i>Add the {{ $starters }} standard treatments to edit</button></form>
    </div></div>
@else
    <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th style="width:70px">Order</th><th>Treatment</th><th>Address</th><th>Photo</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
        @foreach ($treatments as $t)
            <tr><td>{{ $t->sort_order }}</td>
                <td><a href="{{ route('website.treatments.edit', $t) }}" class="fw-semibold"><i class="bi {{ $t->icon }} me-1"></i>{{ $t->title }}</a><div class="small text-muted">{{ \Illuminate\Support\Str::limit($t->summary, 90) }}</div></td>
                <td class="small text-muted">/treatments/{{ $t->slug }}</td>
                <td>@if ($t->image_path)<img src="{{ \App\Support\SiteImages::url($t->image_path) }}" alt="" style="height:38px;border-radius:6px">@else<span class="text-muted small">none</span>@endif</td>
                <td>@include('partials.active-badge', ['active' => $t->is_active])</td>
                <td class="text-end text-nowrap">
                    <a href="{{ route('website.treatments.edit', $t) }}" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
                    <form method="POST" action="{{ route('website.treatments.destroy', $t) }}" class="d-inline" onsubmit="return confirm('Remove “{{ $t->title }}” from the website?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" title="Remove"><i class="bi bi-trash"></i></button></form>
                </td></tr>
        @endforeach
        </tbody></table></div></div>
@endif
@endsection
