@extends('marketing.layout')
@section('title', 'Solutions')
@section('description', 'How different people in a clinic use the platform, and how deep each specialty goes.')
@section('content')
@include('marketing.partials.head', ['crumb' => 'Solutions', 'eyebrow' => 'Solutions', 'heading' => 'One platform, built around <em>who</em> uses it.', 'lead' => 'The people in a clinic each need something different from the software. These are the verified capabilities each of them uses.'])
@php
    $roles = [
        ['Front desk', 'calendar', 'Appointments', 'Book, reschedule and track appointments, register patients and take payments, with doctor availability visible while on the phone.', ['Day and week calendar', 'Patient registration and search', 'Receipts and dues']],
        ['Doctors', 'doctors', 'Doctors', 'See your schedule, record the consultation in a structured template that fits the specialty, and keep treatment history with the patient.', ['Schedules and branch assignments', 'Structured consultation notes', 'Treatment history']],
        ['Accounts and billing', 'billing', 'Billing', 'Itemised invoices with a GST breakdown, part payments, instalment plans and clear outstanding balances, plus expenses and profit and loss.', ['Invoices and receipts', 'EMI plans and dues', 'GST and expense reports']],
        ['Owners and managers', 'reports', 'Reports', 'Compare collections, dues, appointments and profit across branches, control who can see what, and review an audit trail of changes.', ['Reports by date and branch', 'Roles and permissions', 'Audit log']],
        ['Patients', 'portal', 'Patient portal', 'Patients sign in separately to see their own visits, treatment, bills and payments. Staff decide who gets a login.', ['Own visits and treatment', 'Own bills and payments', 'Separate sign-in from staff']],
    ];
@endphp
<section class="section">
    <div class="wrap">
        @foreach ($roles as $i => [$role, $shot, $label, $text, $points])
            <div class="split {{ $i % 2 ? 'flip' : '' }}">
                <div class="split-copy"><p class="eyebrow">For {{ strtolower($role) }}</p><h2>{{ $role }}</h2><p>{{ $text }}</p><ul class="ticks">@foreach ($points as $pt)<li>{{ $pt }}</li>@endforeach</ul></div>
                @if (is_file(public_path('img/product/'.$shot.'.webp')))
                    @include('marketing.partials.frame', ['shot' => $shot, 'label' => $label, 'alt' => $role.': '.$label])
                @else
                    <div></div>
                @endif
            </div>
        @endforeach
    </div>
</section>
<section class="section alt">
    <div class="wrap two-col">
        <div><p class="eyebrow">Clinic types</p><h2>How deep each specialty goes</h2><p class="muted" style="font-size:1.05rem">The platform is for general clinics. Consultation templates differ by specialty and not all are equally deep: dental is a full module, some have a structured template, and some a basic template that can be extended. It is not a hospital management system.</p></div>
        <dl class="dlist" style="grid-template-columns:1fr">@foreach ((array) config('specialties.registry') as $row)<div><dt>{{ $row['label'] }}<span class="level">{{ $row['level'] }}</span></dt></div>@endforeach</dl>
    </div>
</section>
@include('marketing.partials.cta', ['title' => 'Does it fit your clinic?', 'text' => 'Tell us how your clinic works and we will show you exactly how the platform would handle it.'])
@endsection
