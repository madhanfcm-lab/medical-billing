<ul class="nav nav-pills mb-3">
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('website.content*') ? 'active' : '' }}" href="{{ route('website.content') }}"><i class="bi bi-pencil-square me-1"></i>{{ __('Content') }}</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('website.treatments.*') ? 'active' : '' }}" href="{{ route('website.treatments.index') }}"><i class="bi bi-list-stars me-1"></i>{{ __('Treatments') }}</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('website.gallery.*') ? 'active' : '' }}" href="{{ route('website.gallery.index') }}"><i class="bi bi-images me-1"></i>{{ __('Gallery') }}</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('website.appearance*') ? 'active' : '' }}" href="{{ route('website.appearance') }}"><i class="bi bi-palette me-1"></i>{{ __('Appearance') }}</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('website.cases.*') ? 'active' : '' }}" href="{{ route('website.cases.index') }}"><i class="bi bi-emoji-smile me-1"></i>{{ __('Smiles') }}</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('website.articles.*') ? 'active' : '' }}" href="{{ route('website.articles.index') }}"><i class="bi bi-journal-text me-1"></i>{{ __('Articles') }}</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('website.visitors') ? 'active' : '' }}" href="{{ route('website.visitors') }}"><i class="bi bi-graph-up-arrow me-1"></i>{{ __('Visitors') }}</a></li>
    <li class="nav-item"><a class="nav-link {{ request()->routeIs('website.seo') ? 'active' : '' }}" href="{{ route('website.seo') }}"><i class="bi bi-search me-1"></i>{{ __('SEO check') }}</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ route('doctors.index') }}"><i class="bi bi-person-badge me-1"></i>{{ __('Doctors') }}</a></li>
    <li class="nav-item"><a class="nav-link" href="{{ route('branches.index') }}"><i class="bi bi-buildings me-1"></i>{{ __('Branches') }}</a></li>
    <li class="nav-item ms-auto"><a class="nav-link border" href="{{ url('/') }}" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i>{{ __('View the website') }}</a></li>
</ul>
