@extends('layouts.app')
@section('title', __('Edit page').': '.$page->title)
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('platform.website.pages') }}">{{ __('Pages') }}</a></li><li class="breadcrumb-item active">{{ $page->title }}</li>@endsection
@section('actions')
    <a class="btn btn-outline-secondary" href="{{ route('platform.website.pages.preview', $page) }}" target="_blank" rel="noopener"><i class="bi bi-eye me-1"></i>{{ __('Preview draft') }}</a>
@endsection

@section('content')
@include('platform.website._nav')
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <span class="badge bg-{{ $page->isPublished() ? 'success' : 'secondary' }}">{{ $page->isPublished() ? __('Published') : __('Draft (offline)') }}</span>
    @if ($page->hasUnpublishedChanges())<span class="badge bg-warning text-dark">{{ __('You have unpublished changes') }}</span>@endif
    @if ($page->published_at)<span class="small text-muted">{{ __('Last published') }} {{ format_datetime($page->published_at) }}</span>@endif
</div>

<form method="post" action="{{ route('platform.website.pages.draft', $page) }}">
    @csrf @method('PUT')
    <div class="card mb-3"><div class="card-header fw-semibold">{{ __('Wording') }}</div><div class="card-body row g-3">
        <div class="col-12"><label class="form-label" for="title">{{ __('Page name') }}</label><input id="title" name="title" class="form-control @error('title') is-invalid @enderror" maxlength="150" required value="{{ old('title', $page->title) }}"></div>
        @foreach ($fields as $key => $f)
            @php $name = 'f['.str_replace('.', '__', $key).']'; $id = 'f_'.str_replace('.', '_', $key); $val = old('f.'.str_replace('.', '__', $key), $values[$key]); @endphp
            <div class="col-12">
                <label class="form-label" for="{{ $id }}">{{ ucfirst(str_replace(['.', '_'], ' › ', $key)) }}</label>
                @if ($f[1] === 'text')
                    <input id="{{ $id }}" name="{{ $name }}" class="form-control" maxlength="300" value="{{ $val }}">
                @elseif ($f[1] === 'media')
                    <select id="{{ $id }}" name="{{ $name }}" class="form-select"><option value="">{{ __('Default (application screenshot)') }}</option>@foreach ($media as $m)<option value="{{ $m->id }}" @selected((string) $val === (string) $m->id)>{{ $m->title }} ({{ $m->width }}×{{ $m->height }})</option>@endforeach</select>
                @else
                    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $f[1] === 'list' ? 8 : 4 }}" class="form-control @if ($f[1] === 'list') font-monospace small @endif" maxlength="20000">{{ $val }}</textarea>
                @endif
                @if (! empty($f[2]))<div class="form-text">{{ $f[2] }}</div>@endif
            </div>
        @endforeach
    </div></div>
    <div class="d-flex flex-wrap gap-2 mb-4">
        <button class="btn btn-primary"><i class="bi bi-save me-1"></i>{{ __('Save draft') }}</button>
        <span class="small text-muted align-self-center">{{ __('Saving a draft does not change the live page.') }}</span>
    </div>
</form>

<div class="card mb-3 border-success"><div class="card-body">
    <h2 class="h6">{{ __('Publish') }}</h2>
    @if ($page->draft === null && $page->isPublished())
        <p class="text-muted small mb-0">{{ __('The live page already shows this wording. Save a draft to make changes.') }}</p>
    @else
    <form method="post" action="{{ route('platform.website.pages.publish', $page) }}" class="d-flex flex-wrap gap-3 align-items-center" onsubmit="return confirm('{{ __('Publish this wording to the live website?') }}')">
        @csrf
        <div class="form-check"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="confirm-pub" required><label class="form-check-label" for="confirm-pub">{{ __('I have previewed this page and want visitors to see it.') }}</label></div>
        <button class="btn btn-success"><i class="bi bi-cloud-upload me-1"></i>{{ __('Publish') }}</button>
    </form>
    @error('confirm')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
    @if ($page->draft !== null)
        <form method="post" action="{{ route('platform.website.pages.discard', $page) }}" class="mt-2" onsubmit="return confirm('{{ __('Throw away the unpublished draft?') }}')">@csrf<button class="btn btn-sm btn-outline-secondary">{{ __('Discard draft') }}</button></form>
    @endif
    @endif
</div></div>

<form method="post" action="{{ route('platform.website.pages.seo', $page) }}" class="card mb-3">
    @csrf @method('PUT')
    <div class="card-header fw-semibold">{{ __('Search engines and listing') }} <span class="small fw-normal text-muted">{{ __('(applies as soon as you save)') }}</span></div>
    <div class="card-body row g-3">
        <div class="col-md-6"><label class="form-label" for="meta_title">{{ __('Page title for search results') }}</label><input id="meta_title" name="meta_title" class="form-control" maxlength="120" value="{{ old('meta_title', $page->meta_title) }}"></div>
        <div class="col-md-6"><label class="form-label" for="canonical_url">{{ __('Canonical address (https)') }}</label><input id="canonical_url" name="canonical_url" class="form-control @error('canonical_url') is-invalid @enderror" maxlength="255" value="{{ old('canonical_url', $page->canonical_url) }}">@error('canonical_url')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-12"><label class="form-label" for="meta_description">{{ __('Meta description') }}</label><textarea id="meta_description" name="meta_description" rows="2" class="form-control" maxlength="300">{{ old('meta_description', $page->meta_description) }}</textarea></div>
        <div class="col-md-6"><label class="form-label" for="og_title">{{ __('Share title (Open Graph)') }}</label><input id="og_title" name="og_title" class="form-control" maxlength="120" value="{{ old('og_title', $page->og_title) }}"></div>
        <div class="col-md-6"><label class="form-label" for="og_image_id">{{ __('Share image') }}</label><select id="og_image_id" name="og_image_id" class="form-select"><option value="">{{ __('None') }}</option>@foreach ($media as $m)<option value="{{ $m->id }}" @selected((int) old('og_image_id', $page->og_image_id) === $m->id)>{{ $m->title }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label" for="og_description">{{ __('Share description') }}</label><textarea id="og_description" name="og_description" rows="2" class="form-control" maxlength="300">{{ old('og_description', $page->og_description) }}</textarea></div>
        @unless ($page->isSystem())
            <div class="col-md-6"><label class="form-label" for="slug">{{ __('Web address') }}</label><div class="input-group"><span class="input-group-text">/p/</span><input id="slug" name="slug" class="form-control @error('slug') is-invalid @enderror" maxlength="80" required value="{{ old('slug', $page->slug) }}">@error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror</div></div>
        @endunless
        <div class="col-md-3"><label class="form-label" for="nav_label">{{ __('Menu label') }}</label><input id="nav_label" name="nav_label" class="form-control" maxlength="40" value="{{ old('nav_label', $page->nav_label) }}"></div>
        <div class="col-md-3"><label class="form-label" for="sort">{{ __('Order') }}</label><input id="sort" type="number" name="sort" class="form-control" min="0" max="999" value="{{ old('sort', $page->sort) }}"></div>
        <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="show_in_nav" value="1" id="nav" @checked(old('show_in_nav', $page->show_in_nav))><label class="form-check-label" for="nav">{{ __('Show in the website menu') }}</label></div></div>
        <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="noindex" value="1" id="noindex" @checked(old('noindex', $page->noindex))><label class="form-check-label" for="noindex">{{ __('Ask search engines not to index this page') }}</label></div></div>
        <div class="col-12"><button class="btn btn-primary">{{ __('Save SEO and listing') }}</button></div>
    </div>
</form>

@if ($page->isPublished() && $page->slug !== 'home')
<form method="post" action="{{ route('platform.website.pages.unpublish', $page) }}" class="card mb-3 border-warning" onsubmit="return confirm('{{ __('Take this page offline?') }}')"><div class="card-body d-flex flex-wrap gap-3 align-items-center">
    @csrf
    <div class="form-check"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="confirm-off" required><label class="form-check-label" for="confirm-off">{{ __('Take this page offline (visitors will get "not found").') }}</label></div>
    <button class="btn btn-warning">{{ __('Unpublish') }}</button>
</div></form>
@endif
@unless ($page->isSystem())
<form method="post" action="{{ route('platform.website.pages.destroy', $page) }}" onsubmit="return confirm('{{ __('Delete this page permanently?') }}')">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>{{ __('Delete page') }}</button></form>
@endunless
@endsection
