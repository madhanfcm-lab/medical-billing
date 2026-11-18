@php $initial = strtoupper(mb_substr(preg_replace('/^(dr\.?\s*)/i', '', $d->name), 0, 1)); $full = $full ?? false; @endphp
<article class="doc {{ $full ? 'full' : '' }} reveal" style="--d: {{ ($i ?? 0) % 3 * .08 }}s">
    @php $hasPhoto = $d->photo_path && \App\Support\SiteImages::url($d->photo_path); @endphp
    <div class="photo" style="view-transition-name: dr-{{ \Illuminate\Support\Str::slug($d->name) }}">
        <img src="{{ $hasPhoto ? \App\Support\SiteImages::url($d->photo_path) : asset('images/site/doctor-placeholder.svg') }}" alt="{{ $hasPhoto ? $d->name : $d->name.' (photo coming soon)' }}" width="600" height="630" loading="lazy" decoding="async">
    </div>
    <div class="info">
        <h3>{{ $d->name }}</h3>
        @if ($d->specialization)<div class="role">{{ $d->specialization }}</div>@endif
        @php $quals = array_values(array_filter(array_map('trim', explode(',', (string) $d->qualifications)))); $langs = array_values(array_filter(array_map('trim', explode(',', (string) ($d->languages ?? ''))))); @endphp
        @if ($quals)<div class="badges" aria-label="{{ __('Qualifications') }}">@foreach ($quals as $q)<span class="badge-q">{{ $q }}</span>@endforeach</div>@endif
        @if ($d->experience_years)<span class="meta"><i class="bi bi-award"></i>{{ __(':v1 :v2 of experience', ['v1' => $d->experience_years, 'v2' => \Illuminate\Support\Str::plural('year', $d->experience_years)]) }}</span>@endif
        @if ($langs)<div class="meta-line"><i class="bi bi-translate" aria-hidden="true"></i><span class="sr-only">{{ __('Languages:') }} </span>{{ implode(' · ', $langs) }}</div>@endif
        @if ($d->bio)<p class="bio">{{ $d->bio }}</p>@endif
        <div class="doc-cta" style="display:flex;gap:10px;flex-wrap:wrap"><a class="btn btn-brand btn-sm" href="{{ route('site.doctor', \Illuminate\Support\Str::slug($d->name)) }}">{{ __('View profile') }}</a><a class="btn btn-line btn-sm" href="{{ route('site.contact') }}#enquiry" data-doctor="{{ $d->name }}">{{ __('Book an appointment') }}</a></div>
    </div>
</article>
