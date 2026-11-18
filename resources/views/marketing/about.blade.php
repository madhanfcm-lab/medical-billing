@extends('marketing.layout')
@section('title', 'About Us')
@section('description', 'What '.config('product.name').' is, who it is for and how we approach building it.')
@section('content')
@include('marketing.partials.page-head', ['eyebrow' => 'About Us', 'heading' => 'Software for the business side of a clinic'])
<section class="section"><div class="wrap narrow prose">
    <p>{{ config('product.name') }} is clinic management software for the front desk and the back office: appointments, billing, payments, inventory, expenses, payroll and consultation records, in one system for single clinics and multi-branch groups.</p>
    <h2>What we are focused on</h2>
    <ul>
        <li><strong>The everyday work.</strong> Booking, billing, collecting payments and keeping the books, done quickly by whoever is at the desk.</li>
        <li><strong>Separation.</strong> Every clinic's data is kept apart from every other clinic's, and staff see only what their role allows.</li>
        <li><strong>Honesty about scope.</strong> This is a clinic tool, not a hospital management system, and some specialties are covered in more depth than others. We say which.</li>
    </ul>
    @if (config('product.legal_name'))
        <h2>The company</h2>
        <p>{{ config('product.name') }} is operated by {{ config('product.legal_name') }}.</p>
    @endif
    <p><a class="btn btn-primary" href="{{ route('marketing.demo') }}">Book a Demo</a></p>
</div></section>
@endsection
