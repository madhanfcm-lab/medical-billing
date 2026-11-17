@php
    $same = array_values(array_filter([$site->setting('site_instagram'), $site->setting('site_facebook'), $site->setting('site_youtube')]));
    $multi = count($cards) > 1;
    $graph = collect($cards)->map(fn ($c) => array_filter([
        '@type' => 'Dentist', '@id' => url('/').'#'.$c['slug'], 'name' => $multi ? $clinic.' – '.$c['name'] : $clinic, 'url' => $multi ? $c['url'] : url('/'),
        'image' => $site->heroImage(), 'logo' => logo_url() ?: asset('images/harya_dental_logo.png'), 'telephone' => $c['phone'] ?: null, 'email' => $c['email'] ?: $site->setting('site_public_email'),
        'priceRange' => null, 'hasMap' => $c['directions'] ?? null,
        'address' => $c['address'] ? ['@type' => 'PostalAddress', 'streetAddress' => $c['address'], 'addressLocality' => $site->area(), 'addressRegion' => 'Tamil Nadu', 'addressCountry' => 'IN'] : null,
        'geo' => $c['lat'] && $c['lng'] ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $c['lat'], 'longitude' => (float) $c['lng']] : null,
        'openingHoursSpecification' => \App\Support\OpeningHours::schema($c['hours']) ?: null,
        'areaServed' => $c['areas'] ? collect(preg_split('/\s*,\s*/', $c['areas']))->filter()->values()->all() : $site->area(),
        'sameAs' => $same ?: null, 'foundingDate' => $site->setting('site_established') ?: null,
    ]))->values();
    $site_node = ['@type' => 'WebSite', '@id' => url('/').'#website', 'url' => url('/'), 'name' => $clinic, 'inLanguage' => 'en-IN'];
    $all = $graph->push($site_node)->all();
@endphp
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@graph' => $all], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
