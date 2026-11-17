@extends('layouts.app')
@section('title', __('Website gallery'))
@section('subtitle', __('Your own photographs of the clinic, the team and your work.'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('website.content') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item active">{{ __('Gallery') }}</li>@endsection

@section('content')
@include('website-admin._tabs')
@if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="card mb-4"><div class="card-header">{{ __('Add photos') }}</div>
    <form method="POST" action="{{ route('website.gallery.store') }}" enctype="multipart/form-data" class="card-body row g-3 align-items-end" data-loading-form>
        @csrf
        <div class="col-md-6"><label class="form-label" for="photos">{{ __('Choose photos (up to 20 at once)') }}</label><input type="file" name="photos[]" id="photos" multiple accept="image/png,image/jpeg,image/webp" class="form-control" required></div>
        <div class="col-md-3"><label class="form-label" for="category">{{ __('Shows under') }}</label><select name="category" id="category" class="form-select">@foreach ($categories as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-3"><button class="btn btn-primary w-100"><i class="bi bi-upload me-1"></i>{{ __('Upload') }}</button></div>
        <div class="col-12 form-text">{{ __('Real photos of your clinic, team and treatments build trust. They are resized automatically. Photos you download from your Google Business Profile can be uploaded here.') }}</div>
    </form>
</div>

@if ($photos->isEmpty())
    <div class="text-center text-muted py-5">{{ __('No photos yet. The gallery page stays hidden until you add some.') }}</div>
@else
    <div class="row g-3">
        @foreach ($photos as $p)
            <div class="col-6 col-md-4 col-xl-3"><div class="card h-100">
                <img src="{{ \App\Support\SiteImages::url($p->path) }}" alt="" style="height:170px;object-fit:cover;border-radius:.75rem .75rem 0 0" loading="lazy">
                <form method="POST" action="{{ route('website.gallery.update', $p) }}" class="card-body p-2 d-grid gap-2">@csrf @method('PUT')
                    <input name="caption" value="{{ $p->caption }}" class="form-control form-control-sm" maxlength="160" placeholder="{{ __('Caption (optional)') }}">
                    <div class="d-flex gap-2">
                        <select name="category" class="form-select form-select-sm">@foreach ($categories as $v => $l)<option value="{{ $v }}" @selected($p->category === $v)>{{ $l }}</option>@endforeach</select>
                        <input type="number" name="sort_order" value="{{ $p->sort_order }}" class="form-control form-control-sm" style="width:72px" title="{{ __('Order') }}">
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="form-check mb-0"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act{{ $p->id }}" @checked($p->is_active)><label class="form-check-label small" for="act{{ $p->id }}">{{ __('Show') }}</label></div>
                        <div><button class="btn btn-sm btn-outline-primary">{{ __('Save') }}</button>
                            <button type="submit" form="del{{ $p->id }}" class="btn btn-sm btn-outline-danger" onclick="return confirm('Remove this photo?')"><i class="bi bi-trash"></i></button></div>
                    </div>
                </form>
                <form id="del{{ $p->id }}" method="POST" action="{{ route('website.gallery.destroy', $p) }}" class="d-none">@csrf @method('DELETE')</form>
            </div></div>
        @endforeach
    </div>
@endif
@endsection
