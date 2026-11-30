<section class="cta-dark">
    <div class="wrap">
        <div>
            <h2>{{ $title ?? 'See it running with your own clinic in mind.' }}</h2>
            <p>{{ $text ?? 'Request a demonstration and we will walk through the software with your workflow, your branches and your team in view.' }}</p>
        </div>
        <div class="cta-actions">
            <a class="btn btn-light btn-lg" href="{{ route('marketing.demo') }}">Request a Demo</a>
            <a class="btn btn-outline-light btn-lg" href="{{ route('marketing.contact', ['topic' => 'sales']) }}">Contact Sales</a>
        </div>
    </div>
</section>
