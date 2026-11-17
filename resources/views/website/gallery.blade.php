@extends('website.layout')
@section('title', 'Gallery | '.$clinic)
@section('description', 'Photos of '.$clinic.' in '.$site->text('location').'.')
@section('content')
@include('website.partials.page-hero', ['current' => 'Gallery', 'heading' => __('A look <span class="serif">inside</span>'), 'lead' => 'Our clinic, our team and our work.'])
<section class="section ivory">
    <div class="wrap">
        @if ($categories->count() > 1)
            <div class="tabs glass" data-zone="tabs" data-pill role="group" aria-label="{{ __('Filter photos') }}"><button class="tab" type="button" data-filter="all" aria-pressed="true">{{ __('All') }}</button>@foreach ($categories as $v => $l)<button class="tab" type="button" data-filter="{{ $v }}" aria-pressed="false">{{ $l }}</button>@endforeach</div>
        @endif
        <div class="grid-g">@foreach ($photos as $p)<a href="{{ \App\Support\SiteImages::url($p->path) }}" data-lightbox data-caption="{{ $p->caption }}" data-cat="{{ $p->category }}"><img src="{{ \App\Support\SiteImages::url($p->path) }}" alt="{{ $p->caption ?: $clinic }}" loading="lazy" decoding="async"></a>@endforeach</div>
    </div>
</section>
@include('website.partials.band')
@endsection
