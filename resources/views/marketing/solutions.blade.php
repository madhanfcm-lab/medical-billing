@extends('marketing.layout')
@section('title', 'Solutions')
@section('description', 'How single-doctor clinics, multi-doctor clinics, growing clinics and multi-branch organisations use the clinic management platform.')
@section('content')
@include('marketing.partials.head', ['crumb' => 'Solutions', 'eyebrow' => 'Solutions', 'heading' => e($page->t('intro.heading')), 'lead' => $page->t('intro.text')])
<section class="section">
    <div class="wrap">
        <div class="sol-grid">
            @foreach ($page->rows('items') as $i => $row)
                @php [$title, $text, $points] = array_pad($row, 3, ''); @endphp
                <article class="sol-card">
                    <div class="chip">@include('marketing.partials.ic', ['n' => ['stethoscope', 'users', 'layers', 'building-2'][$i % 4], 'size' => 24])</div>
                    <h2>{{ $title }}</h2>
                    <p>{{ $text }}</p>
                    <ul class="ticks">@foreach (array_filter(array_map('trim', explode(';', $points))) as $pt)<li>{{ $pt }}</li>@endforeach</ul>
                </article>
            @endforeach
        </div>
    </div>
</section>
<section class="section alt">
    <div class="wrap two-col">
        <div><p class="eyebrow">Specialties</p><h2>{{ $page->t('specialty.heading') }}</h2><p class="muted" style="font-size:1.05rem">{{ $page->t('specialty.text') }}</p></div>
        <dl class="dlist" style="grid-template-columns:1fr">@foreach ((array) config('specialties.registry') as $row)<div><dt>{{ $row['label'] }}<span class="level">{{ $row['level'] }}</span></dt></div>@endforeach</dl>
    </div>
</section>
@include('marketing.partials.cta', ['title' => 'Does it fit your clinic?', 'text' => 'Tell us how your clinic works and we will show you how the platform would handle it.'])
@endsection
