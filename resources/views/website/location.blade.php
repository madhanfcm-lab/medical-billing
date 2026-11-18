@extends('website.layout')
@php
    $area = $site->area();
    $title = $c['seo_title'] ?: $site->term('seo_noun').' in '.$c['name'].($area !== '' ? ', '.$area : '').' | '.$clinic;
@endphp
@section('title', $title)
@section('description', $c['seo_description'] ?: \Illuminate\Support\Str::limit(trim($clinic.' at '.($c['address'] ?: $c['name']).'. '.($c['phone'] ? 'Call '.$c['phone'].'. ' : '').$site->term('location_services')), 158))
@if ($c['photo'])@section('og_image', $c['photo'])@endif
@section('content')
@include('website.partials.page-hero', ['current' => $c['name'], 'trail' => ['Locations' => route('site.contact')], 'heading' => ucfirst($site->term('practitioner')).' in '.e($c['name']).($c['name'] === $area || $area === '' ? '' : ', '.e($area)), 'lead' => $c['landmark'] ?: 'Visit '.$clinic.' at '.($c['address'] ?: $c['name']).'.'])
<section class="section">
    <div class="wrap about">
        <div>
            <div class="head" style="margin-bottom:24px"><h2>{{ $clinic }}, {{ $c['name'] }}</h2></div>
            <div class="prose">
                @foreach (preg_split('/\R{2,}/', trim((string) $c['about'])) as $p)@if ($p !== '')<p>{{ $p }}</p>@endif @endforeach
                @if (! $c['about'])<p>{{ __(':v1 at :v2 offers :v3 for the whole family. Call us or send an enquiry and we will arrange a time that suits you.', ['v1' => $clinic, 'v2' => $c['address'] ?: $c['name'], 'v3' => $site->term('care')]) }}</p>@endif
                @if ($c['areas'])<p><strong>{{ __('Patients visit us from:') }}</strong> {{ $c['areas'] }}.</p>@endif
            </div>
            <div class="actions">
                @if ($c['phone'])<a class="btn btn-gold" href="tel:+{{ $c['digits'] }}"><i class="bi bi-telephone-fill"></i>{{ $c['phone'] }}</a>@endif
                <a class="btn btn-line" target="_blank" rel="noopener" href="{{ $c['directions'] }}"><i class="bi bi-sign-turn-right"></i>{{ __('Get directions') }}</a>
            </div>
        </div>
        <div style="display:grid;gap:20px">
            <div class="map-frame"><iframe src="{{ $c['embed'] }}" title="Map of {{ $c['name'] }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe></div>
            @if ($c['hours'])<table class="hours">@foreach ($c['hours'] as $h)<tr><td>{{ $h['days'] }}</td><td>{{ $h['time'] }}</td></tr>@endforeach</table>@endif
        </div>
    </div>
</section>
<section class="section ivory">
    <div class="wrap">
        <div class="head center"><span class="eyebrow">{{ __('Treatments') }}</span><h2>{{ __('What we offer in :v1', ['v1' => $c['name']]) }}</h2></div>
        <div class="cards">@foreach ($treatments as $i => $t)@include('website.partials.treatment-card', ['t' => $t, 'i' => $i])@endforeach</div>
    </div>
</section>
@include('website.partials.enquiry-section')
@endsection
