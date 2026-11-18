@extends('marketing.layout')
@section('title', 'Features')
@section('description', 'Appointments, billing and invoices, payments and EMI, GST, inventory, expenses, payroll, reports, patient portal, multi-branch, API and more.')
@section('content')
@include('marketing.partials.page-head', ['eyebrow' => 'Features', 'heading' => 'Everything the clinic runs on, in one system', 'lead' => 'These are the things the product does today.'])
<section class="section"><div class="wrap">
    <div class="grid grid-3">
        @foreach ($features as $f)
            <article class="card feature">@include('marketing.partials.icon', ['name' => $f['icon']])<h2 class="h3">{{ $f['title'] }}</h2><p>{{ $f['text'] }}</p></article>
        @endforeach
    </div>
</div></section>
@include('marketing.partials.cta')
@endsection
