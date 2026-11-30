<ul class="nav nav-pills mb-3">
    @foreach ([['platform.website.settings', 'Branding & contact', 'bi-palette'], ['platform.website.products', 'Products', 'bi-box-seam'], ['platform.website.plans', 'Pricing', 'bi-tag'], ['platform.website.faqs', 'FAQ', 'bi-question-circle']] as [$r, $l, $i])
        <li class="nav-item"><a class="nav-link @if (request()->routeIs($r) || (str_starts_with($r, 'platform.website.products') && request()->routeIs('platform.website.products.*'))) active @endif" href="{{ route($r) }}"><i class="bi {{ $i }} me-1"></i>{{ __($l) }}</a></li>
    @endforeach
    <li class="nav-item ms-auto"><a class="nav-link" href="{{ route('marketing.home') }}" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i>{{ __('View website') }}</a></li>
</ul>
