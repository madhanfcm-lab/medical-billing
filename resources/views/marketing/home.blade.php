@extends('marketing.layout')
@section('title', 'Clinic management software')
@section('description', \App\Marketing\Site::tagline())
@section('content')
@php
    $heroImg = $page->image('hero.image');
    $shot = fn (string $name) => is_file(public_path('img/product/'.$name.'.webp'));
    $reports = count(app(\App\Reports\ReportRegistry::class)->all());
    $roles = count(\App\Enums\Role::cases());
    $roleIcons = ['calendar-clock', 'stethoscope', 'pill', 'flask-conical', 'user-cog'];
    $stepIcons = ['user-round', 'calendar-clock', 'stethoscope', 'scroll-text', 'pill', 'receipt', 'bell'];
@endphp
<section class="hero">
    <div class="wrap">
        <div class="hero-copy">
            <p class="eyebrow">{{ $page->t('hero.eyebrow') }}</p>
            <h1>{{ $page->em('hero.heading') }}</h1>
            <p class="lead">{{ $page->t('hero.lead') }}</p>
            <div class="hero-actions">
                <a class="btn btn-primary btn-lg" href="{{ route('marketing.demo') }}">{{ $page->t('hero.primary', 'Request a Demo') }}</a>
                <a class="btn btn-ghost btn-lg" href="#tour">{{ $page->t('hero.secondary', 'See it in action') }}</a>
            </div>
            <ul class="facts">@foreach ($page->lines('hero.facts') as $fact)<li>@include('marketing.partials.ic', ['n' => 'badge-check', 'size' => 18]){{ $fact }}</li>@endforeach</ul>
        </div>
        <div class="hero-stage">
            @if ($heroImg)
                <figure class="frame main"><img src="{{ $heroImg->url() }}" width="{{ $heroImg->width }}" height="{{ $heroImg->height }}" alt="{{ $heroImg->alt ?: 'The clinic management platform' }}" fetchpriority="high"></figure>
            @else
                @include('marketing.partials.frame', ['shot' => 'dashboard', 'label' => 'Dashboard', 'alt' => 'The clinic dashboard with today\'s appointments, collections and activity', 'class' => 'main', 'eager' => true])
                @if ($shot('consultation'))@include('marketing.partials.frame', ['shot' => 'consultation', 'label' => 'Consultation', 'alt' => 'A consultation with the allergy banner, vitals and diagnosis', 'class' => 'float', 'noLazy' => true])@endif
                @if ($shot('prescription'))@include('marketing.partials.frame', ['shot' => 'prescription', 'label' => 'Prescription', 'alt' => 'A finalised prescription', 'class' => 'float2', 'noLazy' => true])@endif
            @endif
        </div>
    </div>
    <div class="modules-strip"><div class="wrap">
        @foreach ([['calendar-clock', 'Appointments'], ['stethoscope', 'Consultation'], ['scroll-text', 'Prescriptions'], ['pill', 'Pharmacy'], ['flask-conical', 'Investigations'], ['receipt', 'Billing'], ['wallet', 'Payments & EMI'], ['users', 'HR & payroll'], ['chart-column', 'Reports']] as [$i, $l])
            <span>@include('marketing.partials.ic', ['n' => $i, 'size' => 18]){{ $l }}</span>
        @endforeach
    </div></div>
</section>

<section class="section">
    <div class="wrap">
        <div class="sec-head"><p class="eyebrow">The problem</p><h2>{{ $page->t('problem.heading') }}</h2></div>
        <div class="versus">
            <div class="before"><h3>@include('marketing.partials.ic', ['n' => 'clipboard-list']) Without it</h3><ul>@foreach ($page->lines('problem.before') as $l)<li>@include('marketing.partials.ic', ['n' => 'hourglass', 'size' => 18]){{ $l }}</li>@endforeach</ul></div>
            <div class="after"><h3>@include('marketing.partials.ic', ['n' => 'badge-check']) With the platform</h3><ul>@foreach ($page->lines('problem.after') as $l)<li>@include('marketing.partials.ic', ['n' => 'check', 'size' => 18]){{ $l }}</li>@endforeach</ul></div>
        </div>
    </div>
</section>

<section class="section alt" id="platform">
    <div class="wrap">
        <div class="sec-head"><p class="eyebrow">The platform</p><h2>{{ $page->t('bento.heading') }}</h2><p>{{ $page->t('bento.intro') }}</p></div>
        <div class="bento">
            <article class="tile feat t-7"><div class="chip">@include('marketing.partials.ic', ['n' => 'stethoscope'])</div><h3>Consultation and prescriptions</h3><p>The allergy banner is always on screen. Doctors fill a form that fits the specialty, copy the last visit, and write structured prescriptions from their own favourites. A finalised prescription cannot be edited, only replaced by a new version.</p>@if ($shot('consultation'))<div class="shot"><img src="{{ asset('img/product/consultation.webp') }}" width="1600" height="1000" alt="A finalised consultation" loading="lazy" decoding="async"></div>@endif</article>
            <article class="tile t-5"><div class="chip">@include('marketing.partials.ic', ['n' => 'pill'])</div><h3>Pharmacy and stock</h3><p>Dispense from stock by batch, earliest expiry first. Low-stock and expiry alerts, purchases and transfers between branches.</p>@if ($shot('pharmacy'))<div class="shot"><img src="{{ asset('img/product/pharmacy.webp') }}" width="1600" height="1000" alt="The pharmacy queue" loading="lazy" decoding="async"></div>@endif</article>
            <article class="tile t-4"><div class="chip">@include('marketing.partials.ic', ['n' => 'calendar-clock'])</div><h3>Appointments and queue</h3><p>Day, week and list calendar, walk-ins, check-in and a live waiting queue for every doctor.</p></article>
            <article class="tile t-4"><div class="chip">@include('marketing.partials.ic', ['n' => 'flask-conical'])</div><h3>Investigations</h3><p>Request tests from a catalogue, record results as text or report files, and bill each test once.</p></article>
            <article class="tile t-4"><div class="chip">@include('marketing.partials.ic', ['n' => 'receipt'])</div><h3>Billing and payments</h3><p>Itemised bills with GST, receipts, part payments and instalment plans. Dues always visible.</p></article>
            <article class="tile t-6"><div class="chip">@include('marketing.partials.ic', ['n' => 'chart-column'])</div><h3>Reports that answer real questions</h3><p>{{ $reports }} built-in reports on collections, dues, doctor and branch revenue, expenses, stock and payroll, filtered by date and branch and exportable to Excel and PDF.</p></article>
            <article class="tile t-6"><div class="chip">@include('marketing.partials.ic', ['n' => 'users'])</div><h3>Staff, attendance and payroll</h3><p>Employee records, daily attendance and payroll runs with salary payments, so month-end is not a spreadsheet exercise.</p></article>
        </div>
        <div class="factbar" style="margin-top:28px">
            <div><b>{{ $reports }}</b><span>built-in reports, exportable to Excel and PDF</span></div>
            <div><b>{{ $roles }}</b><span>ready-made roles, adjustable clinic by clinic</span></div>
            <div><b>1</b><span>patient record from booking to follow-up</span></div>
            <div><b>0</b><span>re-typing between desk, doctor, pharmacy and billing</span></div>
        </div>
    </div>
</section>

<section class="section" id="tour">
    <div class="wrap" data-explorer>
        <div class="sec-head"><p class="eyebrow">Product tour</p><h2>{{ $page->t('tour.heading') }}</h2><p>{{ $page->t('tour.intro') }}</p></div>
        @php
            $tour = [
                ['Appointments', 'calendar-clock', 'calendar', 'Calendar and queue', 'The front desk sees the day and week at a glance, checks patients in and adds walk-ins. Each doctor opens their own queue.', ['Day, week and list views', 'Walk-ins straight into the queue', 'Branch-wise calendars']],
                ['Consultation', 'stethoscope', $shot('consultation') ? 'consultation' : 'patient-detail', 'A consultation in minutes', 'Allergies stay on screen. Drafts save as you go, the previous visit can be copied forward, and trends show on the record.', ['Multiple diagnoses and structured findings', 'Forms for general medicine, eye, skin, physio and dental', 'Printable record']],
                ['Prescription', 'scroll-text', $shot('prescription') ? 'prescription' : 'patients', 'Prescriptions the pharmacy can act on', 'Dose, frequency, duration and timing are structured. Doctors keep favourite templates and can repeat the last prescription.', ['Templates and repeat last', 'Finalised means protected', 'Printable and visible to the pharmacy']],
                ['Pharmacy', 'pill', $shot('pharmacy') ? 'pharmacy' : 'inventory', 'Dispense from real stock', 'The pharmacist works from one list. Stock leaves by batch, earliest expiry first, and a medicine out of stock is refused rather than guessed.', ['Batches and expiry dates', 'Partial dispensing adds up exactly', 'Billed only when dispensed']],
                ['Investigations', 'flask-conical', $shot('investigations') ? 'investigations' : 'reports', 'Tests from request to result', 'Doctors request tests, staff work down a list and record the result, and the receptionist bills each test on its own invoice.', ['Test catalogue linked to prices', 'Text results or attached reports', 'Result amendments are audited']],
                ['Billing', 'receipt', 'invoice', 'Bills and payments that add up', 'Itemised invoices with GST breakdown, receipts, part payments and instalment plans, with the outstanding balance always visible.', ['Printable invoices and receipts', 'Full, part or instalment payment', 'Payment modes: cash, UPI, card, bank, cheque']],
                ['Reports', 'chart-column', 'reports', 'Numbers you can act on', 'Collections, dues, revenue by doctor and branch, expenses, stock and payroll, filtered the way you need.', ['Filter by date and branch', 'Export to Excel and PDF', 'Dashboard for the day at a glance']],
            ];
        @endphp
        <div class="tour-tabs explorer-tabs" role="tablist" aria-label="Product tour">
            @foreach ($tour as $i => [$name, $icon, $img])<button type="button" role="tab" id="tab-{{ $i }}" aria-controls="panel-{{ $i }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}">@include('marketing.partials.ic', ['n' => $icon, 'size' => 18]){{ $name }}</button>@endforeach
        </div>
        @foreach ($tour as $i => [$name, $icon, $img, $title, $text, $points])
            <div class="tour-panel" role="tabpanel" id="panel-{{ $i }}" aria-labelledby="tab-{{ $i }}">
                <div><h3>{{ $title }}</h3><p>{{ $text }}</p><ul class="ticks">@foreach ($points as $pt)<li>{{ $pt }}</li>@endforeach</ul></div>
                @include('marketing.partials.frame', ['shot' => $img, 'label' => $name, 'alt' => $title, 'noLazy' => true])
            </div>
        @endforeach
    </div>
</section>

<section class="section night" id="journey">
    <div class="wrap">
        <div class="sec-head"><p class="eyebrow">The patient journey</p><h2>{{ $page->t('journey.heading') }}</h2><p>{{ $page->t('journey.intro') }}</p></div>
        <ol class="journey">@foreach ($page->rows('journey.steps') as [$t, $x])<li><h3>{{ $t }}</h3><p>{{ $x ?? '' }}</p></li>@endforeach</ol>
    </div>
</section>

<section class="section" id="roles">
    <div class="wrap">
        <div class="sec-head"><p class="eyebrow">Your team</p><h2>{{ $page->t('roles.heading') }}</h2><p>{{ $page->t('roles.intro') }}</p></div>
        <div class="roles">@foreach ($page->rows('roles.items') as $i => [$r, $x])<div class="role"><div class="chip">@include('marketing.partials.ic', ['n' => $roleIcons[$i % 5]])</div><h3>{{ $r }}</h3><p>{{ $x ?? '' }}</p></div>@endforeach</div>
    </div>
</section>

<section class="section alt" id="branches">
    <div class="wrap split">
        <div class="split-copy"><p class="eyebrow">Multi-clinic and multi-branch</p><h2>{{ $page->t('branch.heading') }}</h2><p>{{ $page->t('branch.text') }}</p><ul class="ticks">@foreach ($page->lines('branch.points') as $pt)<li>{{ $pt }}</li>@endforeach</ul><p style="margin-top:1.4rem"><a class="link-arrow" href="{{ route('marketing.solutions') }}">See the solutions</a></p></div>
        @include('marketing.partials.frame', ['shot' => 'branches', 'label' => 'Branches', 'alt' => 'Branches under one clinic account'])
    </div>
</section>

<section class="section night" id="security">
    <div class="wrap">
        <div class="sec-head"><p class="eyebrow">Security and control</p><h2>{{ $page->t('security.heading') }}</h2><p>{{ $page->t('security.intro') }}</p></div>
        <div class="cards4">
            @foreach ($page->rows('security.items') as $i => [$t, $x])<div class="card-dark"><div class="chip">@include('marketing.partials.ic', ['n' => ['shield-check', 'key-round', 'history', 'lock'][$i % 4]])</div><h3>{{ $t }}</h3><p>{{ $x ?? '' }}</p></div>@endforeach
        </div>
    </div>
</section>

@if ($plans->isNotEmpty())
<section class="section" id="pricing-preview">
    <div class="wrap">
        <div class="sec-head"><p class="eyebrow">Pricing</p><h2>{{ $page->t('pricing.heading') }}</h2><p>{{ $page->t('pricing.text') }}</p></div>
        <div class="mini-plans">
            @foreach ($plans as $p)
                <div class="mini-plan {{ $p->highlight ? 'hl' : '' }}"><h3>{{ $p->name }}</h3><p class="muted" style="font-size:.95rem">{{ $p->description }}</p><ul class="ticks">@if ($p->branch_limit)<li>{{ $p->branch_limit }}</li>@endif @if ($p->user_limit)<li>{{ $p->user_limit }}</li>@endif @if ($p->support)<li>{{ $p->support }}</li>@endif</ul></div>
            @endforeach
        </div>
        <p style="margin-top:1.8rem"><a class="btn btn-ghost" href="{{ route('marketing.pricing') }}">Compare plans</a> <a class="btn btn-primary" href="{{ route('marketing.pricing.quote') }}">Discuss pricing</a></p>
    </div>
</section>
@endif

@php $faqs = \App\Models\MarketingFaq::query()->where('published', true)->orderBy('sort')->orderBy('id')->limit(5)->get(); @endphp
@if ($faqs->isNotEmpty())
<section class="section alt" id="faq">
    <div class="wrap two-col">
        <div><p class="eyebrow">FAQ</p><h2>Questions clinics ask first</h2><p class="muted">Straight answers, including what the platform does not do.</p><a class="link-arrow" href="{{ route('marketing.faq') }}">All questions</a></div>
        <div class="faq">@foreach ($faqs as $f)<details><summary>{{ $f->question }}</summary><div class="ans">{{ $f->answer }}</div></details>@endforeach</div>
    </div>
</section>
@endif
@include('marketing.partials.cta', ['title' => $page->t('cta.heading'), 'text' => $page->t('cta.text')])
@endsection
