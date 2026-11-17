@extends('layouts.app')
@section('title', __('SEO check'))
@section('subtitle', __('What helps your clinic appear when people search Google, and what is still missing.'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('website.content') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item active">{{ __('SEO check') }}</li>@endsection

@section('content')
@include('website-admin._tabs')
<div class="row g-4">
    <div class="col-lg-8">
        @foreach ($checks as $group => $items)
            <div class="card mb-3"><div class="card-header">{{ $group }}</div><ul class="list-group list-group-flush">
                @foreach ($items as $i)
                    <li class="list-group-item d-flex gap-3 align-items-start">
                        <i class="bi {{ $i['ok'] ? 'bi-check-circle-fill text-success' : ($i['important'] ? 'bi-exclamation-circle-fill text-danger' : 'bi-circle text-warning') }} fs-5"></i>
                        <div class="flex-grow-1"><div class="fw-semibold">{{ $i['label'] }}</div>@unless ($i['ok'])<div class="small text-muted">{{ $i['fix'] }}</div>@endunless</div>
                        @unless ($i['ok'])@if ($i['url'])<a href="{{ $i['url'] }}" class="btn btn-sm btn-outline-primary">{{ __('Fix') }}</a>@endif @endunless
                    </li>
                @endforeach
            </ul></div>
        @endforeach
    </div>
    <div class="col-lg-4">
        <div class="card mb-3"><div class="card-body text-center"><div class="display-5 fw-bold">{{ $score }}%</div><div class="text-muted">{{ __('of the checks are done') }}</div></div></div>
        <div class="card"><div class="card-header">{{ __('Already handled for you') }}</div><ul class="list-group list-group-flush small">
            <li class="list-group-item">{{ __('Titles, descriptions and canonical links on every page') }}</li>
            <li class="list-group-item">{{ __('Business details for Google (name, address, phone, hours, map position)') }}</li>
            <li class="list-group-item">{{ __('Breadcrumbs, FAQs, treatment and article data') }}</li>
            <li class="list-group-item">{{ __('A sitemap at') }} <a href="{{ $sitemap }}" target="_blank" rel="noopener">{{ $sitemap }}</a> {{ __('and a robots.txt') }}</li>
            <li class="list-group-item">{{ __('Staff and sign-in pages are kept out of Google') }}</li>
            <li class="list-group-item">{{ __('Fast, mobile-friendly pages with resized pictures') }}</li>
        </ul></div>
        <p class="small text-muted mt-3">{{ __('Nobody can promise a Google ranking. Real photos, your Google listing, reviews and useful articles matter most, and results take a few weeks.') }}</p>
    </div>
</div>
@endsection
