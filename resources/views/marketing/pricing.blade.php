@extends('marketing.layout')
@section('title', 'Pricing')
@section('description', 'How the product is priced: per branch, with staff, patients and records not charged per head.')
@section('content')
@include('marketing.partials.page-head', ['eyebrow' => 'Pricing', 'heading' => 'Priced per branch', 'lead' => 'You pay for the branches you run. Staff, patients and records are not charged per head.'])
<section class="section"><div class="wrap">
    <div class="grid price-grid" style="max-width:34rem;margin-inline:auto">
        <article class="card price">
            <h2 class="h3">The platform</h2>
            @if ($pricing['price'])
                <p class="amount">{{ $pricing['price'] }}@if ($pricing['per'])<span> {{ $pricing['per'] }}</span>@endif</p>
            @else
                <p class="amount">Contact us</p>
            @endif
            @if ($pricing['trial'])<p class="badge">{{ $pricing['trial'] }}</p>@endif
            <ul class="ticks">
                <li>Appointments, billing, payments and EMI</li><li>Inventory, expenses, payroll and reports</li><li>Patient portal and REST API</li><li>Your clinic's data kept apart from every other clinic</li>
            </ul>
            <a class="btn btn-primary" href="{{ route('marketing.demo') }}">Book a Demo</a>
        </article>
    </div>
    <p class="fineprint center" style="margin-top:2rem">Amounts shown here are set by us and may change. GST and payment terms are confirmed in your subscription invoice.</p>
</div></section>
@include('marketing.partials.cta', ['title' => 'Want the exact number for your clinic?', 'text' => 'Tell us how many branches you run and we will confirm the price.'])
@endsection
