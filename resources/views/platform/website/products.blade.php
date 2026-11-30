@extends('layouts.app')
@section('title', __('Website products'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('platform.website.settings') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item active">{{ __('Products') }}</li>@endsection
@section('actions')<a href="{{ route('platform.website.products.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('New product') }}</a>@endsection
@section('content')
@include('platform.website._nav')
<div class="card"><div class="card-body">
    <table class="table align-middle mb-0">
        <thead><tr><th>{{ __('Product') }}</th><th>{{ __('Status') }}</th><th>{{ __('Shown') }}</th><th class="text-end">{{ __('Edit') }}</th></tr></thead>
        <tbody>
        @foreach ($products as $p)
            <tr><td><strong>{{ $p->name }}</strong><br><span class="small text-muted">{{ $p->tagline }}</span></td>
                <td><span class="badge bg-{{ $p->isLive() ? 'success' : 'secondary' }}">{{ $p->isLive() ? __('Live') : __('Hidden') }}</span></td>
                <td>{{ $p->published ? __('Yes') : __('No') }}</td>
                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('platform.website.products.edit', $p) }}">{{ __('Edit') }}</a></td></tr>
        @endforeach
        </tbody>
    </table>
</div></div>
@endsection
