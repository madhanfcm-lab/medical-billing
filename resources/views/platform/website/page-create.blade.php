@extends('layouts.app')
@section('title', __('New website page'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('platform.website.pages') }}">{{ __('Pages') }}</a></li><li class="breadcrumb-item active">{{ __('New') }}</li>@endsection
@section('content')
@include('platform.website._nav')
<form method="post" action="{{ route('platform.website.pages.store') }}" class="card" style="max-width:640px"><div class="card-body row g-3">
    @csrf
    <p class="text-muted small mb-0">{{ __('A custom page has a heading and paragraphs. It starts as a draft, so nobody sees it until you publish it.') }}</p>
    <div class="col-12"><label class="form-label" for="title">{{ __('Page title') }} <span class="text-danger">*</span></label><input id="title" name="title" class="form-control @error('title') is-invalid @enderror" maxlength="150" required value="{{ old('title') }}">@error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-12"><label class="form-label" for="slug">{{ __('Web address (optional)') }}</label><div class="input-group"><span class="input-group-text">/p/</span><input id="slug" name="slug" class="form-control @error('slug') is-invalid @enderror" maxlength="80" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="{{ __('made from the title if left empty') }}" value="{{ old('slug') }}">@error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror</div><div class="form-text">{{ __('Lower-case letters, numbers and hyphens.') }}</div></div>
    <div class="col-12"><button class="btn btn-primary">{{ __('Create draft') }}</button> <a href="{{ route('platform.website.pages') }}" class="btn btn-light">{{ __('Cancel') }}</a></div>
</div></form>
@endsection
