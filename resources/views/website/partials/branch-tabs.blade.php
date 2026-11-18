{{-- One tab per branch: address, today's status, hours, phone, map. Without JavaScript every branch is simply listed. --}}
<div class="btabs" data-tabs>
    @if (count($cards) > 1)
        <div class="btab-list glass" data-zone="tabs" data-pill role="tablist" aria-label="{{ __('Choose a branch') }}">
            @foreach ($cards as $i => $c)
                <button type="button" role="tab" id="bt-{{ $i }}" aria-controls="bp-{{ $i }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? '0' : '-1' }}" data-tab>{{ $c['name'] }}</button>
            @endforeach
        </div>
    @endif
    @foreach ($cards as $i => $c)
        <div class="btab-panel" role="tabpanel" id="bp-{{ $i }}" @if (count($cards) > 1) aria-labelledby="bt-{{ $i }}" @endif data-panel>
            <div class="btab-info">
                <div class="btab-head">
                    <h3><a href="{{ $c['url'] }}">{{ $c['name'] }}</a></h3>
                    @if ($c['open_now'] === true)<span class="pill-open"><i class="bi bi-circle-fill"></i>{{ __('Open now') }}</span>@elseif ($c['open_now'] === false)<span class="pill-closed"><i class="bi bi-circle-fill"></i>{{ __('Closed now') }}</span>@endif
                </div>
                @if ($c['landmark'])<p class="btab-land">{{ $c['landmark'] }}</p>@endif
                <div class="kv"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i><div><span class="t">{{ $c['address'] ?: 'Address coming soon' }}</span></div></div>
                @if ($c['phone'])<div class="kv"><i class="bi bi-telephone-fill" aria-hidden="true"></i><div><a href="tel:+{{ $c['digits'] }}">{{ $c['phone'] }}</a></div></div>@endif
                @if ($c['hours'])<div class="kv"><i class="bi bi-clock-fill" aria-hidden="true"></i><table class="hours"><caption class="sr-only">{{ __('Opening hours') }}</caption>@foreach ($c['hours'] as $h)<tr><th scope="row">{{ $h['days'] }}</th><td>{{ $h['time'] }}</td></tr>@endforeach</table></div>@endif
                @if ($c['facilities'])<div class="facs">@foreach ($c['facilities'] as $f)<span>{{ $f }}</span>@endforeach</div>@endif
                <div class="loc-actions">
                    @if ($c['phone'])<a class="btn btn-brand btn-sm" href="tel:+{{ $c['digits'] }}"><i class="bi bi-telephone-fill"></i>{{ __('Call') }}</a>@endif
                    @if ($c['wa'])<a class="btn btn-line btn-sm" target="_blank" rel="noopener" href="https://wa.me/{{ $c['wa'] }}?text={{ rawurlencode('Hello, I would like to book at '.$c['name'].'.') }}"><i class="bi bi-whatsapp"></i>{{ __('WhatsApp') }}</a>@endif
                    <a class="btn btn-line btn-sm" target="_blank" rel="noopener" href="{{ $c['directions'] }}"><i class="bi bi-sign-turn-right"></i>{{ __('Directions') }}</a>
                    <a class="btn btn-gold btn-sm" href="{{ route('site.book') }}?branch={{ $c['id'] }}">{{ __('Book here') }}</a>
                </div>
            </div>
            <div class="btab-map">
                @if ($c['photo'])<img src="{{ $c['photo'] }}" alt="{{ $c['name'] }} branch" width="900" height="600" loading="lazy" decoding="async">@endif
                <iframe src="{{ $c['embed'] }}" title="Map of {{ $c['name'] }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
            </div>
        </div>
    @endforeach
</div>
