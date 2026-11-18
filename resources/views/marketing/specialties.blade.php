@extends('marketing.layout')
@section('title', 'Specialties')
@section('description', 'The specialties supported and how deep the support goes for each: a full module, a structured template, or a basic extensible template.')
@section('content')
@include('marketing.partials.page-head', ['eyebrow' => 'Specialties', 'heading' => 'Specialty support, stated honestly', 'lead' => 'Every specialty gets billing, appointments and records. What differs is how specific the consultation side is.'])
<section class="section"><div class="wrap">
    <div class="notice"><strong>This is not a hospital management system.</strong> It is built for clinics. It does not cover in-patient wards, bed management, laboratory or radiology workflows.</div>
    <div class="grid grid-2">
        @foreach ($specialties as $s)
            <article class="card spec"><h2 class="h3">{{ $s['label'] }}</h2><p class="level">{{ $s['level'] }}</p><p>{{ $levels[$s['level']] ?? '' }}</p></article>
        @endforeach
    </div>
    <h2 class="section-title" style="margin-top:3rem">What the levels mean</h2>
    <dl class="defs">
        @foreach ($levels as $name => $text)<div><dt>{{ $name }}</dt><dd>{{ $text }}</dd></div>@endforeach
    </dl>
</div></section>
@include('marketing.partials.cta', ['title' => 'Not sure your specialty fits?', 'text' => 'Ask us. We will tell you plainly what is there today.'])
@endsection
