{{-- Payment and care promises: only what the clinic's own wording already says, plus insurance when the clinic switches it on. --}}
@php
    $items = array_values(array_filter([
        ['bi-credit-card-2-front', 'EMI for bigger treatments', 'Braces, aligners and implants in monthly payments'],
        $site->acceptsInsurance() ? ['bi-shield-check', 'Insurance accepted', 'Ask the front desk about your plan'] : null,
        ['bi-receipt', 'Clear estimate first', 'Options and cost explained before treatment'],
        ['bi-heart-pulse', 'Same-day urgent care', 'Call us for a toothache or broken tooth'],
    ]));
@endphp
<section class="paystrip" aria-label="{{ __('Payment and care') }}">
    <div class="wrap"><ul>@foreach ($items as [$icon, $title, $text])<li><span class="pi"><i class="bi {{ $icon }}"></i></span><span><b>{{ $title }}</b>{{ $text }}</span></li>@endforeach</ul></div>
</section>
