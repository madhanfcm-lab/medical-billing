@php $faqs = $faqs ?? config('website.faqs'); @endphp
<section class="section {{ $tone ?? 'ivory' }}" id="faq">
    <div class="wrap">
        <div class="head center reveal"><span class="eyebrow">{{ __('Questions') }}</span><h2>{{ $heading ?? 'Good to' }} <span class="serif">{{ $accent ?? 'know' }}</span></h2></div>
        <div class="faq">
            @foreach ($faqs as $i => $f)
                <details class="reveal" style="--d: {{ $i * .04 }}s" @if ($i === 0) open @endif><summary>{{ $f['q'] }}<i class="bi bi-plus-lg"></i></summary><div class="ans">{{ $f['a'] }}</div></details>
            @endforeach
        </div>
    </div>
</section>
