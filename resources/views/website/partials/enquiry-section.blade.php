<section class="section navy" id="enquiry">
    <div class="wrap">
        <div class="enq">
            <div class="enq-copy reveal">
                <span class="eyebrow">Book an appointment</span>
                <h2>Tell us what you need. <span class="serif">We'll call you.</span></h2>
                <p>Send a few details and our team will ring you back to find a time that suits you.</p>
                <ul class="perks">
                    <li><i class="bi bi-lightning-charge-fill"></i><span><b>Takes about a minute</b>Your name, number and what you need.</span></li>
                    <li><i class="bi bi-telephone-inbound-fill"></i><span><b>A real person calls you back</b>To agree the day and time that suits you.</span></li>
                    <li><i class="bi bi-shield-check"></i><span><b>Nothing to pay online</b>You pay at the clinic, after your treatment.</span></li>
                </ul>
                @if ($phone)<div class="callbox"><small>Prefer to talk? Call us</small><a href="tel:+{{ $phoneDigits }}">{{ $phone }}</a></div>@endif
            </div>
            <div class="form-card reveal" style="--d:.1s">
                <h3>Request an appointment</h3>
                <p class="sub">Fields marked <em style="color:var(--bad);font-style:normal">*</em> are needed.</p>
                @include('website.partials.enquiry-form', ['uid' => 'main', 'treatment' => $treatment ?? ''])
            </div>
        </div>
    </div>
</section>
