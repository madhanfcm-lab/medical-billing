@extends('marketing.layout')
@section('title', $product->name)
@section('description', (string) ($product->tagline ?: $product->summary))
@section('content')
@php
    $sections = [
        ['appointments', 'Appointments', 'calendar', 'Appointments and doctors', 'A day and week calendar to book, reschedule and track appointments, with each doctor\'s schedule and availability in view.', ['Book, reschedule and track', 'Doctor schedules and availability', 'Branch-wise views']],
        ['patients', 'Patients and records', 'patients', 'Patient management and clinical records', 'One record per patient with contact details, visits, treatment and balances. Consultation notes use structured templates by specialty.', ['Searchable patient list', 'Visit history and clinical records', 'Separate patient portal for bills and visits']],
        ['billing', 'Billing and payments', 'billing', 'Billing, invoices and payments', 'Itemised bills with discounts and GST, printable invoices, part payments and instalment plans, with the outstanding balance always visible.', ['Invoices with GST breakdown', 'Part payments and EMI plans', 'Dues and payment history']],
        ['inventory', 'Inventory', 'inventory', 'Inventory and purchasing', 'Stock, purchases, purchase returns and transfers between branches, valued by moving average, with low-stock alerts.', ['Purchases and returns', 'Branch-to-branch transfers', 'Low-stock alerts']],
        ['team', 'Staff and payroll', 'attendance', 'Staff, attendance and payroll', 'Employee records, daily attendance and salary payments, so month-end payroll is not a spreadsheet exercise.', ['Employee records', 'Daily attendance', 'Salary payments']],
        ['reports', 'Reports', 'reports', 'Reports and administration', 'Collections, outstanding balances, appointments, GST, expenses and profit and loss, filterable by date and branch.', ['Filter by date and branch', 'GST and expenses', 'Audit log of changes']],
    ];
@endphp
<section class="page-head">
    <div class="wrap">
        <p class="crumbs"><a href="{{ route('marketing.home') }}">Home</a> / <a href="{{ route('marketing.products') }}">Products</a> / {{ $product->name }}</p>
        <p class="eyebrow">Product</p>
        <h1>{{ $product->name }}</h1>
        <p class="lead">{{ $product->summary ?: $product->tagline }}</p>
        @if ($product->audience)<p class="fineprint">{{ $product->audience }}</p>@endif
        <div class="hero-actions"><a class="btn btn-primary btn-lg" href="{{ route('marketing.demo', ['product' => $product->slug]) }}">Request a Demo</a><a class="btn btn-ghost btn-lg" href="#enquire">Make an Enquiry</a></div>
    </div>
</section>
<nav class="subnav" aria-label="On this page"><div class="wrap">
    <a href="#capabilities">Capabilities</a><a href="#workflow">Workflow</a><a href="#included">What is included</a><a href="#multi-branch">Multi-branch</a><a href="#security">Security</a><a href="#enquire">Enquire</a>
</div></nav>

<section class="section" id="capabilities">
    <div class="wrap">
        <div class="stage" style="margin-top:0">@include('marketing.partials.frame', ['shot' => 'dashboard', 'label' => 'Dashboard', 'alt' => 'The clinic dashboard', 'class' => 'main', 'eager' => true])</div>
        <div style="margin-top:clamp(56px,8vw,112px)">
        @foreach ($sections as $i => [$id, $label, $shot, $title, $text, $points])
            <div class="split {{ $i % 2 ? 'flip' : '' }}" id="{{ $id }}">
                <div class="split-copy"><p class="eyebrow">{{ $label }}</p><h2>{{ $title }}</h2><p>{{ $text }}</p><ul class="ticks">@foreach ($points as $pt)<li>{{ $pt }}</li>@endforeach</ul></div>
                @include('marketing.partials.frame', ['shot' => $shot, 'label' => $label, 'alt' => $title])
            </div>
        @endforeach
        </div>
    </div>
</section>

@if ($product->workflow)
<section class="section alt" id="workflow">
    <div class="wrap">
        <div class="sec-head"><p class="eyebrow">Workflow</p><h2>How a clinic day flows</h2></div>
        <ol class="timeline fit">@foreach ((array) $product->workflow as $s)<li><h3>{{ $s['title'] }}</h3><p>{{ $s['text'] }}</p></li>@endforeach</ol>
    </div>
</section>
@endif

<section class="section" id="included">
    <div class="wrap">
        <div class="sec-head"><p class="eyebrow">What is included</p><h2>Everything in the platform</h2></div>
        @if ($product->features)
            <dl class="dlist">@foreach ((array) $product->features as $f)<div><dt>{{ $f['title'] }}</dt><dd>{{ $f['text'] }}</dd></div>@endforeach</dl>
        @endif
        @if ($product->benefits)
            <div style="margin-top:56px"><p class="eyebrow">Benefits</p><ul class="ticks" style="grid-template-columns:repeat(auto-fit,minmax(260px,1fr));column-gap:40px">@foreach ((array) $product->benefits as $b)<li>{{ $b }}</li>@endforeach</ul></div>
        @endif
    </div>
</section>

<section class="section alt">
    <div class="wrap two-col">
        <div id="multi-branch">
            <p class="eyebrow">Multi-branch</p><h2>Many branches, one view</h2>
            <p class="muted" style="font-size:1.05rem">{{ $product->multi_branch }}</p>
            @include('marketing.partials.frame', ['shot' => 'branches', 'label' => 'Branches', 'alt' => 'Branches in the clinic platform'])
        </div>
        <div id="security">
            <p class="eyebrow">Security</p><h2>Separate, controlled, recorded</h2>
            <p class="muted" style="font-size:1.05rem">{{ $product->security }}</p>
            <p><a class="link-arrow" href="{{ route('marketing.pricing') }}">Pricing and quotation</a></p>
        </div>
    </div>
</section>

<section class="section" id="enquire">
    <div class="wrap two-col">
        <div><p class="eyebrow">Enquire</p><h2>Ask about {{ $product->name }}</h2><p class="muted">Send a question about this product. Every enquiry is saved and answered by our team.</p></div>
        <div class="form-card">
            @include('marketing.partials.flash')
            <form method="post" action="{{ route('marketing.products.enquiry', $product->slug) }}" data-once novalidate>
                @csrf
                <div class="form-grid">
                    @include('marketing.partials.field', ['name' => 'name', 'label' => 'Your name', 'required' => true, 'auto' => 'name'])
                    @include('marketing.partials.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'auto' => 'email'])
                    @include('marketing.partials.field', ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'auto' => 'tel'])
                    @include('marketing.partials.field', ['name' => 'organization', 'label' => 'Clinic or organisation', 'auto' => 'organization'])
                    @include('marketing.partials.field', ['name' => 'message', 'label' => 'Your question', 'type' => 'textarea', 'required' => true, 'wide' => true])
                </div>
                <div class="hp" aria-hidden="true"><label>Leave this empty<input type="text" name="website_url" tabindex="-1" autocomplete="off"></label></div>
                <div class="form-actions"><button type="submit" class="btn btn-primary btn-lg">Send enquiry</button></div>
            </form>
        </div>
    </div>
</section>
@endsection
