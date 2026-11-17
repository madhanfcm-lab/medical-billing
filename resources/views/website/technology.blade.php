@extends('website.layout')
@section('title', 'Technology & Facilities | '.$clinic.', '.$site->area())
@section('description', 'The facilities and equipment at '.$clinic.' in '.$site->text('location').', and what they mean for your care.')
@php $tech = $site->technology(); $any = collect($cards)->contains(fn ($c) => ! empty($c['facilities'])); @endphp
@section('content')
@include('website.partials.page-hero', ['current' => 'Technology & Facilities', 'heading' => __('Technology &amp; facilities'), 'lead' => 'What you will find at our clinics.'])
<h2 class="sr-only">{{ __('Facilities at each branch') }}</h2>
<section class="section"><div class="wrap">
    @if ($tech)<div class="article" style="margin-bottom:48px"><div class="prose">@foreach (preg_split('/\R{2,}/', trim($tech)) as $p)<p>{{ $p }}</p>@endforeach</div></div>@endif
    @if ($any)
        <div class="resources">@foreach ($cards as $c)@if ($c['facilities'])<div class="res"><h3><i class="bi bi-buildings"></i>{{ $c['name'] }}</h3><ul>@foreach ($c['facilities'] as $f)<li>{{ $f }}</li>@endforeach</ul></div>@endif @endforeach</div>
    @endif
    <p class="notice" style="margin-top:36px">{!! __('Technology supports your dentist\'s judgement; it does not guarantee a result. Your dentist will explain what is suitable for you.') !!}</p>
</div></section>
@include('website.partials.enquiry-section')
@endsection
