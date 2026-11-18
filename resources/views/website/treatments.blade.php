@extends('website.layout')
@section('title', ucfirst($site->term('care')).' treatments | '.$clinic)
@section('description', ucfirst($site->term('care')).' treatments at '.$clinic.': '.$treatments->pluck('title')->take(5)->implode(', ').' and more'.$site->inLocation().'.')
@section('content')
@include('website.partials.page-hero', ['current' => 'Treatments', 'heading' => __(':v1 treatments, <span class="serif">explained clearly</span>', ['v1' => e(ucfirst($site->term('care')))]), 'lead' => 'A clear diagnosis, honest options and careful treatment, explained before we begin.'])
<h2 class="sr-only">{{ __('Treatments') }}</h2>
<section class="section ivory">
    <div class="wrap">
        @php $cats = $treatments->pluck('category')->filter()->unique()->values(); @endphp
        @if ($cats->count() > 1)
            <div class="tabs glass" data-zone="tabs" data-pill role="group" aria-label="{{ __('Filter treatments') }}" data-filter-group><button class="tab" type="button" data-cat-filter="all" aria-pressed="true">{{ __('All') }}</button>@foreach ($cats as $cat)<button class="tab" type="button" data-cat-filter="{{ $cat }}" aria-pressed="false">{{ $cat }}</button>@endforeach</div>
        @endif
        <div class="cards" data-cat-grid>@foreach ($treatments as $i => $t)@include('website.partials.treatment-card', ['t' => $t, 'i' => $i])@endforeach</div>
        <div class="pills reveal"><span class="lbl">{{ __('Also available:') }}</span>@foreach ($site->copy('more_treatments') as $m)<span class="pill"><i class="bi bi-check2-circle"></i>{{ $m }}</span>@endforeach</div>
    </div>
</section>
@include('website.partials.enquiry-section')
@include('website.partials.faq')
@endsection
