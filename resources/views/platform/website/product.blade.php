@extends('layouts.app')
@section('title', $product->exists ? $product->name : __('New product'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('platform.website.products') }}">{{ __('Products') }}</a></li><li class="breadcrumb-item active">{{ $product->exists ? __('Edit') : __('New') }}</li>@endsection
@section('content')
@php
    $pairs = fn ($items) => collect((array) $items)->map(fn ($x) => ($x['title'] ?? '').' | '.($x['text'] ?? ''))->implode("\n");
    $f = fn ($k) => old($k, $product->{$k});
@endphp
<form method="post" action="{{ $product->exists ? route('platform.website.products.update', $product) : route('platform.website.products.store') }}">
    @csrf @if ($product->exists) @method('PUT') @endif
    <div class="card mb-3"><div class="card-body row g-3">
        <div class="col-md-6"><label class="form-label" for="name">{{ __('Name') }}</label><input id="name" name="name" class="form-control @error('name') is-invalid @enderror" required maxlength="150" value="{{ $f('name') }}">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-2"><label class="form-label" for="status">{{ __('Status') }}</label><select id="status" name="status" class="form-select"><option value="live" @selected($f('status') === 'live')>{{ __('Live') }}</option><option value="upcoming" @selected($f('status') === 'upcoming')>{{ __('Hidden (not on the website)') }}</option></select></div>
        <div class="col-md-2"><label class="form-label" for="icon">{{ __('Icon') }}</label><select id="icon" name="icon" class="form-select">@foreach (\App\Marketing\Site::GLYPHS as $k => $l)<option value="{{ $k }}" @selected($f('icon') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label" for="sort">{{ __('Order') }}</label><input id="sort" type="number" name="sort" class="form-control" min="0" max="999" value="{{ $f('sort') }}"></div>
        <div class="col-12"><label class="form-label" for="tagline">{{ __('Tagline') }}</label><input id="tagline" name="tagline" class="form-control" maxlength="255" value="{{ $f('tagline') }}"></div>
        <div class="col-12"><label class="form-label" for="summary">{{ __('Overview') }}</label><textarea id="summary" name="summary" rows="3" class="form-control">{{ $f('summary') }}</textarea></div>
        <div class="col-12"><label class="form-label" for="audience">{{ __('Who it is for') }}</label><textarea id="audience" name="audience" rows="2" class="form-control">{{ $f('audience') }}</textarea></div>
    </div></div>
    <div class="alert alert-info">{{ __('Only describe what the product really does. Only products set to Live appear on the website; products are never shown as upcoming.') }}</div>
    <div class="card mb-3"><div class="card-body row g-3">
        <div class="col-12"><label class="form-label" for="features">{{ __('Features (one per line: Title | description)') }}</label><textarea id="features" name="features" rows="8" class="form-control font-monospace small">{{ old('features', $pairs($product->features)) }}</textarea></div>
        <div class="col-md-6"><label class="form-label" for="modules">{{ __('Modules (one per line)') }}</label><textarea id="modules" name="modules" rows="5" class="form-control">{{ old('modules', implode("\n", (array) $product->modules)) }}</textarea></div>
        <div class="col-md-6"><label class="form-label" for="benefits">{{ __('Benefits (one per line)') }}</label><textarea id="benefits" name="benefits" rows="5" class="form-control">{{ old('benefits', implode("\n", (array) $product->benefits)) }}</textarea></div>
        <div class="col-12"><label class="form-label" for="workflow">{{ __('Workflow steps (one per line: Step | description)') }}</label><textarea id="workflow" name="workflow" rows="5" class="form-control font-monospace small">{{ old('workflow', $pairs($product->workflow)) }}</textarea></div>
        <div class="col-md-6"><label class="form-label" for="multi_branch">{{ __('Multi-branch') }}</label><textarea id="multi_branch" name="multi_branch" rows="3" class="form-control">{{ $f('multi_branch') }}</textarea></div>
        <div class="col-md-6"><label class="form-label" for="security">{{ __('Security') }}</label><textarea id="security" name="security" rows="3" class="form-control">{{ $f('security') }}</textarea></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="published" name="published" value="1" @checked($product->exists ? $product->published : true)><label class="form-check-label" for="published">{{ __('Show on the website') }}</label></div></div>
    </div></div>
    <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>{{ __('Save product') }}</button>
    <a class="btn btn-outline-secondary" href="{{ route('platform.website.products') }}">{{ __('Back') }}</a>
</form>
@endsection
