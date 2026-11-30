@extends('marketing.layout')
@section('title', 'Products')
@section('description', 'Our software product: the Clinic Management Platform for appointments, records, billing, payments, inventory and staff.')
@section('content')
@include('marketing.partials.head', ['crumb' => 'Products', 'eyebrow' => 'Products', 'heading' => 'Software for the way <em>clinics</em> really run.', 'lead' => 'Our product brings the front desk, the doctors and the accounts of a clinic into one platform.'])
@foreach ($products as $p)
<section class="section {{ $loop->even ? 'alt' : '' }}">
    <div class="wrap">
        <div class="split">
            <div class="split-copy">
                <p class="eyebrow">Product</p>
                <h2>{{ $p->name }}</h2>
                <p>{{ $p->summary ?: $p->tagline }}</p>
                @if ($p->modules)<ul class="ticks">@foreach (array_slice((array) $p->modules, 0, 6) as $m)<li>{{ $m }}</li>@endforeach</ul>@endif
                <div class="hero-actions"><a class="btn btn-primary" href="{{ route('marketing.products.show', $p->slug) }}">View the platform</a><a class="btn btn-ghost" href="{{ route('marketing.demo') }}">Request a Demo</a></div>
            </div>
            @if ($p->slug === 'clinic-management')
                @include('marketing.partials.frame', ['shot' => 'dashboard', 'label' => 'Dashboard', 'alt' => 'The clinic dashboard', 'eager' => $loop->first])
            @endif
        </div>
    </div>
</section>
@endforeach
@include('marketing.partials.cta')
@endsection
