<section class="band">
    <div class="wrap reveal">
        <span class="eyebrow">{{ __('Ready when you are') }}</span>
        <h2>{{ $site->term('cta_lead') }} <span class="serif">{{ $site->term('cta_title') }}</span></h2>
        <p>{{ __('Book a check-up today. We will look after the rest, gently and clearly.') }}</p>
        <div class="actions">
            <a href="{{ route('site.contact') }}#enquiry" class="btn btn-light"><i class="bi bi-calendar2-check-fill"></i>{{ __('Book Appointment') }}</a>
            @if ($phone)<a href="tel:+{{ $phoneDigits }}" class="btn btn-ghost"><i class="bi bi-telephone-fill"></i>{{ $phone }}</a>@endif
        </div>
    </div>
</section>
