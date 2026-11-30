<ul class="nav nav-pills mb-3 flex-wrap">
    @foreach ([['platform.website.pages', 'Pages', 'bi-file-earmark-richtext', 'platform.website.pages*'], ['platform.website.settings', 'Branding & contact', 'bi-palette', 'platform.website.settings*'], ['platform.website.products', 'Products', 'bi-box-seam', 'platform.website.products*'], ['platform.website.plans', 'Pricing', 'bi-tag', 'platform.website.plans*'], ['platform.website.faqs', 'FAQ', 'bi-question-circle', 'platform.website.faqs*'], ['platform.website.media', 'Images', 'bi-images', 'platform.website.media*'], ['platform.site-enquiries.index', 'Enquiries', 'bi-inbox', 'platform.site-enquiries.*'], ['platform.website.changes', 'Change log', 'bi-clock-history', 'platform.website.changes']] as [$r, $label, $icon, $pattern])
        <li class="nav-item"><a class="nav-link @if (request()->routeIs($pattern)) active @endif" href="{{ route($r) }}"><i class="bi {{ $icon }} me-1"></i>{{ __($label) }}</a></li>
    @endforeach
    <li class="nav-item ms-auto"><a class="nav-link" href="{{ route('marketing.home') }}" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i>{{ __('View website') }}</a></li>
</ul>
