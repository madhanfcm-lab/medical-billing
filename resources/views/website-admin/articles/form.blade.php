@extends('layouts.app')
@php $editing = $article->exists; @endphp
@section('title', $editing ? 'Edit article' : 'New article')
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('website.content') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item"><a href="{{ route('website.articles.index') }}">{{ __('Articles') }}</a></li><li class="breadcrumb-item active">{{ $editing ? __('Edit') : __('New') }}</li>@endsection

@section('content')
<form method="POST" action="{{ $editing ? route('website.articles.update', $article) : route('website.articles.store') }}" class="card" style="max-width:900px" enctype="multipart/form-data" novalidate data-loading-form>
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-12">@include('partials.field', ['name' => 'title', 'label' => __('Title'), 'value' => $article->title, 'required' => true, 'maxlength' => 150, 'placeholder' => __('e.g. What to do when you have a toothache at night')])</div>
        <div class="col-12">@include('partials.field', ['name' => 'excerpt', 'label' => __('Summary'), 'value' => $article->excerpt, 'required' => true, 'maxlength' => 300, 'help' => __('One or two sentences. Shown on the blog list and under the title.')])</div>
        <div class="col-12">
            <label for="body" class="form-label">{{ __('Article') }} <span class="text-danger">*</span></label>
            <textarea name="body" id="body" rows="14" maxlength="30000" class="form-control @error('body') is-invalid @enderror">{{ old('body', $article->body) }}</textarea>
            <div class="invalid-feedback">{{ $errors->first('body') }}</div>
            <div class="form-text">{{ __('Leave a blank line between paragraphs. Start a line with') }} <code>## </code> {{ __('for a heading and') }} <code>- </code> {{ __('for a bullet. Write only what is true and clinically sound.') }}</div>
        </div>
        <div class="col-md-4">@include('partials.field', ['name' => 'author', 'label' => __('Written by'), 'value' => $article->author, 'maxlength' => 100, 'placeholder' => 'Dr. …'])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'published_at', 'label' => __('Date'), 'type' => 'date', 'value' => optional($article->published_at)->format('Y-m-d'), 'help' => __('A future date schedules it.')])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'slug', 'label' => __('Web address'), 'value' => $article->slug, 'maxlength' => 100, 'help' => __('Made from the title if blank.')])</div>
        <div class="col-12">@include('settings._image-field', ['field' => 'image', 'remove' => 'remove_image', 'title' => __('Picture'), 'url' => \App\Support\SiteImages::url($article->image_path), 'box' => '84px', 'boxWidth' => '140px', 'accept' => 'image/png,image/jpeg,image/webp', 'help' => __('Optional. Up to 8 MB; resized automatically.')])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'seo_title', 'label' => __('Google title (optional)'), 'value' => $article->seo_title, 'maxlength' => 70, 'help' => __('Up to 60 characters. Blank uses the title.')])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'seo_description', 'label' => __('Google description (optional)'), 'value' => $article->seo_description, 'maxlength' => 170, 'help' => __('About 150 characters. Blank uses the summary.')])</div>
        <div class="col-12"><div class="form-check form-switch"><input type="hidden" name="is_published" value="0"><input class="form-check-input" type="checkbox" role="switch" name="is_published" id="is_published" value="1" @checked(old('is_published', $article->is_published))><label class="form-check-label" for="is_published">{{ __('Published on the website') }}</label></div></div>
    </div>
    <div class="card-footer d-flex justify-content-between"><a href="{{ route('website.articles.index') }}" class="btn btn-light">{{ __('Cancel') }}</a><button class="btn btn-primary px-4">{{ $editing ? __('Save changes') : __('Add article') }}</button></div>
</form>
@endsection
