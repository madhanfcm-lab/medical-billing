@extends('marketing.layout')
@section('title', 'Clinic management software')
@section('description', \App\Marketing\Site::tagline())
@section('content')
@php
    $live = $products->first();
    $specialties = (array) config('specialties.registry');
@endphp
<section class="hero">
    <div class="wrap">
        <div class="hero-copy">
            <p class="eyebrow">Clinic Management Platform</p>
            <h1>Run every part of your clinic from <em>one connected system.</em></h1>
            <p class="lead">{{ \App\Marketing\Site::name() }} builds the software that keeps appointments, patient records, billing, payments, inventory and staff working together, for single clinics and multi-branch groups.</p>
            <div class="hero-actions">
                <a class="btn btn-primary btn-lg" href="{{ route('marketing.demo') }}">Request a Demo</a>
                <a class="btn btn-ghost btn-lg" href="{{ $live ? route('marketing.products.show', $live->slug) : route('marketing.products') }}">Explore the platform</a>
            </div>
            <ul class="facts"><li>Multi-branch ready</li><li>Role-based access</li><li>Patient portal</li><li>Built for clinics, not hospitals</li></ul>
        </div>
        <div class="stage">
            @include('marketing.partials.frame', ['shot' => 'dashboard', 'label' => 'Dashboard', 'alt' => 'The clinic dashboard showing today\'s appointments, collections and activity', 'class' => 'main', 'eager' => true])
            @include('marketing.partials.frame', ['shot' => 'calendar', 'label' => 'Appointments', 'alt' => 'The appointment calendar with doctors and bookings for the week', 'class' => 'float'])
        </div>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <p class="eyebrow">Why it exists</p>
        <p class="statement">A diary at the front desk, a register for the doctor, a spreadsheet for the accounts. <span>We built one platform where the appointment, the consultation, the bill and the payment all belong to the same patient record.</span></p>
    </div>
</section>

<section class="section alt" id="platform">
    <div class="wrap">
        <div class="sec-head"><p class="eyebrow">The platform</p><h2>What your team works in every day</h2><p>Real screens from the running application, shown with demonstration data.</p></div>

        <div class="split">
            <div class="split-copy">
                <h2>Appointments and doctors, always in view</h2>
                <p>The front desk sees the whole day and week at a glance, and each doctor's schedule and availability, so the right patient lands with the right person.</p>
                <ul class="ticks"><li>Day and week calendar to book, reschedule and track</li><li>Doctor schedules and availability</li><li>Branch-wise views for multi-branch clinics</li></ul>
            </div>
            @include('marketing.partials.frame', ['shot' => 'calendar', 'label' => 'Appointments', 'alt' => 'Appointment calendar'])
        </div>

        <div class="split flip">
            <div class="split-copy">
                <h2>One record for every patient</h2>
                <p>Contact details, visits, treatment and balances live together. Consultation notes use structured templates that fit the specialty, from a full dental module to basic templates you can extend.</p>
                <ul class="ticks"><li>Searchable patient list for the front desk</li><li>Visit history and clinical records</li><li>Patients can see their own bills and visits in a separate portal</li></ul>
            </div>
            @include('marketing.partials.frame', ['shot' => 'patients', 'label' => 'Patients', 'alt' => 'Patient list'])
        </div>

        <div class="split">
            <div class="split-copy">
                <h2>Billing and payments that add up</h2>
                <p>Itemised bills for services and treatments, with discounts and a GST breakdown. Record full or part payments, set up instalment plans and always know what is due.</p>
                <ul class="ticks"><li>Printable invoices with GST breakdown</li><li>Part payments and EMI plans</li><li>Outstanding balance for every patient</li></ul>
            </div>
            @include('marketing.partials.frame', ['shot' => 'billing', 'label' => 'Billing', 'alt' => 'Invoices and payments'])
        </div>
    </div>
</section>

<section class="section" id="modules">
    <div class="wrap" data-explorer>
        <div class="sec-head"><p class="eyebrow">Beyond the front desk</p><h2>The rest of the clinic, covered</h2></div>
        @php
            $tabs = [
                ['Inventory', 'inventory', 'Stock, purchases and transfers', 'Track stock, purchases, purchase returns and transfers between branches, valued by moving average, with low-stock alerts.'],
                ['Team', 'attendance', 'Attendance and payroll', 'Employee records, daily attendance and salary payments in one place, so the month-end payroll is not a spreadsheet exercise.'],
                ['Reports', 'reports', 'Reports and administration', 'Collections, outstanding balances, appointments, GST, expenses and profit and loss, filterable by date and branch.'],
                ['Doctors', 'doctors', 'Doctors and specialties', 'Doctor profiles, schedules and branch assignments, with roles and permissions deciding who can see and do what.'],
            ];
        @endphp
        <div class="explorer-tabs" role="tablist" aria-label="Platform modules">
            @foreach ($tabs as $i => [$name, $shot])<button type="button" role="tab" id="tab-{{ $shot }}" aria-controls="panel-{{ $shot }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}">{{ $name }}</button>@endforeach
        </div>
        @foreach ($tabs as [$tabName, $shot, $tabTitle, $tabText])
            <div class="explorer-panel" role="tabpanel" id="panel-{{ $shot }}" aria-labelledby="tab-{{ $shot }}">
                <div><h3 style="font-size:1.4rem">{{ $tabTitle }}</h3><p class="muted">{{ $tabText }}</p></div>
                @include('marketing.partials.frame', ['shot' => $shot, 'label' => $tabName, 'alt' => $tabTitle, 'noLazy' => true])
            </div>
        @endforeach
    </div>
</section>

<section class="section alt" id="how-it-works">
    <div class="wrap">
        <div class="sec-head"><p class="eyebrow">How it works</p><h2>From first visit to follow-up</h2><p>One patient record carries through every step.</p></div>
        <ol class="timeline">
            @foreach ([['Register', 'Create the patient record once, at the front desk or by the patient themselves.'], ['Appointment', 'Book a doctor, a time and a branch on the calendar.'], ['Consultation', 'The doctor records the visit and any treatment in the clinical record.'], ['Billing', 'Services and treatments become an itemised invoice with GST.'], ['Payment', 'Collect in full, in part or through an instalment plan.'], ['Follow-up', 'Track follow-ups and dues so no patient or payment is forgotten.']] as [$t, $x])
                <li><h3>{{ $t }}</h3><p>{{ $x }}</p></li>
            @endforeach
        </ol>
    </div>
</section>

<section class="section" id="clinic-types">
    <div class="wrap two-col">
        <div>
            <p class="eyebrow">Clinic types</p>
            <h2>A general clinic platform, honest about depth</h2>
            <p class="muted" style="font-size:1.05rem">The core of the platform is the same for every clinic. Consultation templates differ by specialty, and we say plainly how deep each one goes.</p>
            <a class="link-arrow" href="{{ route('marketing.solutions') }}">See the solutions</a>
        </div>
        <dl class="dlist" style="grid-template-columns:1fr">
            @foreach ($specialties as $row)<div><dt>{{ $row['label'] }}<span class="level">{{ $row['level'] }}</span></dt></div>@endforeach
        </dl>
    </div>
</section>

<section class="section alt" id="security">
    <div class="wrap">
        <div class="sec-head"><p class="eyebrow">Security and control</p><h2>Built to be trusted with patient records</h2></div>
        <dl class="dlist four">
            <div><span class="k">01</span><dt>Separate by design</dt><dd>Each clinic is its own tenant. One clinic can never see another's records.</dd></div>
            <div><span class="k">02</span><dt>Role-based access</dt><dd>Admin, receptionist, doctor and custom permission sets decide who can see and do what, per branch.</dd></div>
            <div><span class="k">03</span><dt>Audit trail</dt><dd>Important changes are recorded with who made them and when.</dd></div>
            <div><span class="k">04</span><dt>Protected sign-in</dt><dd>Sign-in is protected against repeated guessing and forms against forged requests.</dd></div>
        </dl>
    </div>
</section>
@include('marketing.partials.cta')
@endsection
