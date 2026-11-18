<section class="cta-band">
    <div class="wrap">
        <h2>{{ $title ?? 'See it with your own clinic in mind' }}</h2>
        <p>{{ $text ?? 'Tell us about your clinic and we will show you how the product would work for it.' }}</p>
        <a class="btn btn-light btn-lg" href="{{ route('marketing.demo') }}">Book a Demo</a>
    </div>
</section>
