@extends('layouts.app')
@section('title', __('Website images'))
@section('subtitle', __('Logo, favicon, hero pictures, banners and share images. JPG, PNG or WebP up to 4 MB.'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('platform.website.settings') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item active">{{ __('Images') }}</li>@endsection
@section('content')
@include('platform.website._nav')
@if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<form method="post" action="{{ route('platform.website.media.store') }}" enctype="multipart/form-data" class="card mb-3"><div class="card-body row g-3 align-items-end">
    @csrf
    <div class="col-md-4"><label class="form-label" for="file">{{ __('Image') }} <span class="text-danger">*</span></label><input id="file" type="file" name="file" class="form-control" accept="image/jpeg,image/png,image/webp" required></div>
    <div class="col-md-3"><label class="form-label" for="mtitle">{{ __('Title') }}</label><input id="mtitle" name="title" class="form-control" maxlength="150"></div>
    <div class="col-md-3"><label class="form-label" for="malt">{{ __('Description for screen readers') }}</label><input id="malt" name="alt" class="form-control" maxlength="255"></div>
    <div class="col-md-2"><button class="btn btn-primary w-100"><i class="bi bi-upload me-1"></i>{{ __('Upload') }}</button></div>
</div></form>
<div class="row g-3">
    @forelse ($items as $m)
        <div class="col-6 col-md-4 col-xl-3"><div class="card h-100">
            <img src="{{ $m->url() }}" class="card-img-top" alt="{{ $m->alt }}" style="aspect-ratio:16/10;object-fit:cover" loading="lazy">
            <div class="card-body">
                <form method="post" action="{{ route('platform.website.media.update', $m) }}" class="vstack gap-1">@csrf @method('PUT')
                    <input name="title" class="form-control form-control-sm" maxlength="150" value="{{ $m->title }}" aria-label="{{ __('Title') }}">
                    <input name="alt" class="form-control form-control-sm" maxlength="255" value="{{ $m->alt }}" placeholder="{{ __('Description for screen readers') }}" aria-label="{{ __('Description') }}">
                    <div class="small text-muted">{{ $m->width }}×{{ $m->height }} · {{ number_format($m->size / 1024) }} KB</div>
                    <button class="btn btn-sm btn-outline-primary">{{ __('Save') }}</button>
                </form>
                <form method="post" action="{{ route('platform.website.media.destroy', $m) }}" class="mt-1" onsubmit="return confirm('{{ __('Delete this image?') }}')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger w-100">{{ __('Delete') }}</button></form>
            </div>
        </div></div>
    @empty
        <p class="text-muted">{{ __('No images yet.') }}</p>
    @endforelse
</div>
<div class="mt-3">{{ $items->links() }}</div>
@endsection
