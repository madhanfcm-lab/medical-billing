@extends('layouts.app')
@section('title', __('Appearance'))
@section('subtitle', __('The colours, light and dark mode, liquid glass, shape, type and motion of your whole website, in one place.'))
@section('breadcrumbs')<li class="breadcrumb-item"><a href="{{ route('website.content') }}">{{ __('Website') }}</a></li><li class="breadcrumb-item active">{{ __('Appearance') }}</li>@endsection

@section('content')
@include('website-admin._tabs')
@if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<div class="row g-4 align-items-start">
    <div class="col-xl-5">
        <form method="POST" action="{{ route('website.appearance.update') }}" id="themeForm" novalidate>
            @csrf @method('PUT')
            <input type="hidden" name="preset" id="preset" value="{{ $theme['preset'] }}">

            <div class="card mb-3"><div class="card-header">{{ __('A. Brand colours') }}</div><div class="card-body">
                <div class="small text-muted mb-2">{{ __('Ready-made looks (one click):') }}</div>
                <div class="row g-2 mb-3">@foreach ($presets as $key => $p)
                    <div class="col-6"><button type="button" class="btn btn-outline-secondary w-100 text-start preset-btn" data-preset="{{ $key }}" data-primary="{{ $p['primary'] }}" data-accent="{{ $p['accent'] }}" data-tone="{{ $p['tone'] }}">
                        <span class="d-flex align-items-center gap-2"><span class="d-inline-flex"><i class="rounded-circle border" style="width:20px;height:20px;background:{{ $p['primary'] }}"></i><i class="rounded-circle border ms-n1" style="width:20px;height:20px;margin-left:-6px;background:{{ $p['accent'] }}"></i></span><span class="fw-semibold small">{{ $p['label'] }}</span></span>
                        <span class="d-block small text-muted mt-1">{{ $p['hint'] }}</span></button></div>
                @endforeach</div>
                <div class="row g-3">
                    <div class="col-6"><label class="form-label" for="primary">{{ __('Primary colour') }}</label><input type="color" class="form-control form-control-color w-100" id="primary" name="primary" value="{{ $theme['primary'] }}"><div class="form-text">{{ __('Dark sections, buttons, headings.') }}</div></div>
                    <div class="col-6"><label class="form-label" for="accent">{{ __('Accent colour') }}</label><input type="color" class="form-control form-control-color w-100" id="accent" name="accent" value="{{ $theme['accent'] }}"><div class="form-text">{{ __('Highlights and the main button.') }}</div></div>
                    <div class="col-12"><div class="form-label">{{ __('Background tone') }}</div>
                        <div class="btn-group w-100" role="group" aria-label="{{ __('Background tone') }}">@foreach ($tones as $k => $t)<input type="radio" class="btn-check" name="tone" id="tone-{{ $k }}" value="{{ $k }}" @checked($theme['tone'] === $k)><label class="btn btn-outline-secondary" for="tone-{{ $k }}">{{ $t['label'] }}</label>@endforeach</div></div>
                    <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="dark_own" name="dark_own" value="1" @checked($darkOwn)><label class="form-check-label" for="dark_own">{{ __('Choose my own dark-mode colours') }} <span class="text-muted">{{ __('(otherwise they are made from the colours above)') }}</span></label></div></div>
                    <div class="col-12 row g-3 mx-0 {{ $darkOwn ? '' : 'd-none' }}" id="darkOwn">
                        <div class="col-6"><label class="form-label" for="primary_dark">{{ __('Primary in dark mode') }}</label><input type="color" class="form-control form-control-color w-100" id="primary_dark" name="primary_dark" value="{{ $theme['primary_dark'] ?: '#37588A' }}"></div>
                        <div class="col-6"><label class="form-label" for="accent_dark">{{ __('Accent in dark mode') }}</label><input type="color" class="form-control form-control-color w-100" id="accent_dark" name="accent_dark" value="{{ $theme['accent_dark'] ?: '#D9A84F' }}"></div>
                    </div>
                </div>
                <hr>
                <div class="fw-semibold mb-2"><i class="bi bi-universal-access me-1"></i>{{ __('Readability check (WCAG AA, 4.5 : 1)') }}</div>
                <div id="report" class="small"></div>
            </div></div>

            <div class="card mb-3"><div class="card-header">{{ __('B. Light and dark mode') }}</div><div class="card-body row g-3">
                <div class="col-12"><label class="form-label" for="mode">{{ __('What visitors see first') }}</label>
                    <select class="form-select" id="mode" name="mode">@foreach (['system' => 'Follow the visitor\'s device', 'light' => 'Light', 'dark' => 'Dark'] as $v => $l)<option value="{{ $v }}" @selected($theme['mode'] === $v)>{{ $l }}</option>@endforeach</select>
                    <div class="form-text">{{ __('Visitors can change it, and their choice is remembered on their device.') }}</div></div>
                <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="show_toggle" name="show_toggle" value="1" @checked($theme['show_toggle'])><label class="form-check-label" for="show_toggle">{{ __('Show the light / dark button in the header') }}</label></div></div>
            </div></div>

            <div class="card mb-3"><div class="card-header">{{ __('C. Liquid glass') }}</div><div class="card-body row g-3">
                <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="glass" name="glass" value="1" @checked($theme['glass'])><label class="form-check-label" for="glass">{{ __('Use the see-through, softly blurred glass look') }}</label></div></div>
                <div class="col-12"><label class="form-label d-flex justify-content-between" for="glass_intensity"><span>{{ __('Clear') }}</span><span class="fw-semibold" id="gi">{{ $theme['glass_intensity'] }}%</span><span>{{ __('Tinted') }}</span></label>
                    <input type="range" class="form-range" min="0" max="100" id="glass_intensity" name="glass_intensity" value="{{ $theme['glass_intensity'] }}"><div class="form-text">{{ __('More clear shows more of what is behind it; more tinted is more solid. Text on glass always stays readable.') }}</div></div>
                <div class="col-12"><div class="form-label">{{ __('Where glass is used') }}</div>
                    @foreach ($zones as $k => $l)<div class="form-check"><input class="form-check-input" type="checkbox" name="glass_zones[]" id="gz-{{ $k }}" value="{{ $k }}" @checked(in_array($k, $theme['glass_zones'], true))><label class="form-check-label" for="gz-{{ $k }}">{{ $l }}</label></div>@endforeach
                    <div class="form-text">{{ __('Long text, forms, FAQ answers and the footer are always solid, so they are easy to read. This site has no cookie banner (it uses no cookies).') }}</div></div>
            </div></div>

            <div class="card mb-3"><div class="card-header">{{ __('D. Shape and type') }}</div><div class="card-body row g-3">
                <div class="col-12"><div class="form-label">{{ __('Corners') }}</div><div class="btn-group w-100" role="group" aria-label="{{ __('Corner radius') }}">@foreach ($radii as $k => $r)<input type="radio" class="btn-check" name="radius" id="rad-{{ $k }}" value="{{ $k }}" @checked($theme['radius'] === $k)><label class="btn btn-outline-secondary" for="rad-{{ $k }}">{{ $r['label'] }}</label>@endforeach</div></div>
                <div class="col-12"><label class="form-label" for="font">{{ __('Fonts') }}</label><select class="form-select" id="font" name="font">@foreach ($fonts as $k => $f)<option value="{{ $k }}" @selected($theme['font'] === $k)>{{ $f['label'] }}</option>@endforeach</select></div>
            </div></div>

            <div class="card mb-3"><div class="card-header">{{ __('E. Motion') }}</div><div class="card-body row g-3">
                <div class="col-12"><div class="btn-group w-100" role="group" aria-label="{{ __('Motion level') }}">@foreach (['full' => 'Full', 'subtle' => 'Subtle', 'off' => 'Off'] as $k => $l)<input type="radio" class="btn-check" name="motion" id="mo-{{ $k }}" value="{{ $k }}" @checked($theme['motion'] === $k)><label class="btn btn-outline-secondary" for="mo-{{ $k }}">{{ $l }}</label>@endforeach</div>
                    <div class="form-text"><b>{{ __('Full') }}</b>{{ __(': fades, gentle parallax, pointer glow, a slow colour mesh.') }} <b>{{ __('Subtle') }}</b>{{ __(': simple fades only.') }} <b>{{ __('Off') }}</b>{{ __(': nothing moves. Visitors who ask their device for less motion never see the effects.') }}</div></div>
                <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="page_transitions" name="page_transitions" value="1" @checked($theme['page_transitions'])><label class="form-check-label" for="page_transitions">{{ __('Smooth page-to-page transitions') }} <span class="text-muted">{{ __('(supported browsers only)') }}</span></label></div></div>
            </div></div>

            <div class="d-flex flex-wrap gap-2 mb-4">
                <button class="btn btn-primary px-4"><i class="bi bi-check2 me-1"></i>{{ __('Save') }}</button>
                <a href="{{ route('website.appearance') }}" class="btn btn-light">{{ __('Discard changes') }}</a>
                <button type="submit" form="resetForm" class="btn btn-outline-danger ms-auto" onclick="return confirm('Go back to the Navy & Gold look?')">{{ __('Reset to default') }}</button>
            </div>
        </form>
        <form method="POST" action="{{ route('website.appearance.reset') }}" id="resetForm">@csrf</form>

        <div class="card"><div class="card-header">{{ __('Earlier looks (last 10 saves)') }}</div>
            @if (! count($history))<div class="card-body text-muted small">{{ __('Nothing yet. Each time you save, the look you replaced is kept here.') }}</div>
            @else<ul class="list-group list-group-flush">@foreach ($history as $i => $h)
                <li class="list-group-item d-flex align-items-center gap-3">
                    <span class="d-inline-flex"><i class="rounded-circle border" style="width:22px;height:22px;background:{{ $h['theme']['primary'] }}"></i><i class="rounded-circle border" style="width:22px;height:22px;margin-left:-6px;background:{{ $h['theme']['accent'] }}"></i></span>
                    <div class="flex-grow-1 small"><div class="fw-semibold">{{ $presets[$h['theme']['preset']]['label'] ?? 'Custom' }}</div><div class="text-muted">{{ format_datetime($h['at']) }}</div></div>
                    <form method="POST" action="{{ route('website.appearance.restore', $i) }}">@csrf<button class="btn btn-sm btn-outline-secondary">{{ __('Restore') }}</button></form>
                </li>@endforeach</ul>@endif
        </div>
    </div>

    <div class="col-xl-7">
        <div class="card position-sticky" style="top:84px">
            <div class="card-header d-flex flex-wrap align-items-center gap-2 justify-content-between"><span><i class="bi bi-eye me-1"></i>{{ __('Live preview') }} <span class="text-muted small">{{ __('(your home page, before you save)') }}</span></span>
                <span class="d-flex gap-2">
                    <span class="btn-group btn-group-sm" role="group" aria-label="{{ __('Preview mode') }}"><input type="radio" class="btn-check" name="pvMode" id="pv-light" value="light" checked><label class="btn btn-outline-secondary" for="pv-light"><i class="bi bi-sun"></i> {{ __('Light') }}</label><input type="radio" class="btn-check" name="pvMode" id="pv-dark" value="dark"><label class="btn btn-outline-secondary" for="pv-dark"><i class="bi bi-moon-stars"></i> {{ __('Dark') }}</label></span>
                    <span class="btn-group btn-group-sm" role="group" aria-label="{{ __('Preview size') }}"><input type="radio" class="btn-check" name="pvSize" id="pv-desk" value="desktop" checked><label class="btn btn-outline-secondary" for="pv-desk"><i class="bi bi-display"></i> {{ __('Desktop') }}</label><input type="radio" class="btn-check" name="pvSize" id="pv-mob" value="mobile"><label class="btn btn-outline-secondary" for="pv-mob"><i class="bi bi-phone"></i> {{ __('Mobile') }}</label></span>
                </span></div>
            <div class="card-body p-2 bg-body-tertiary text-center" style="height:78vh">
                <iframe id="pv" title="{{ __('Live preview of the website home page') }}" src="{{ url('/') }}?theme_preview=1" style="width:100%;height:100%;border:0;border-radius:10px;background:#fff;transition:width .25s"></iframe>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.getElementById('themeForm'), pv = document.getElementById('pv'), report = document.getElementById('report');
    const csrf = form.querySelector('input[name=_token]').value, url = @json(route('website.appearance.preview'));
    let timer, last = null;

    const data = () => { const fd = new FormData(form); fd.delete('_method'); return fd; };
    const esc = s => String(s).replace(/[&<>]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]));
    const paintReport = rows => {
        const bad = rows.filter(r => !r.ok);
        report.innerHTML = (bad.length ? '<div class="alert alert-warning py-2 mb-2"><i class="bi bi-exclamation-triangle me-1"></i>' + bad.length + ' thing' + (bad.length > 1 ? 's need' : ' needs') + ' attention.</div>' : '<div class="alert alert-success py-2 mb-2"><i class="bi bi-check-circle me-1"></i>Everything passes in light and dark mode.</div>')
            + '<table class="table table-sm mb-0"><tbody>' + rows.map(r => '<tr class="' + (r.ok ? '' : 'table-warning') + '"><td>' + (r.ok ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-exclamation-triangle-fill text-warning"></i>') + '</td><td>' + esc(r.label) + ' <span class="text-muted">(' + r.mode + ')</span><div class="text-muted">' + esc(r.message) + (r.suggest ? ' Try <code style="color:' + r.suggest + '">' + r.suggest + '</code>.' : '') + '</div></td><td class="text-end text-nowrap">' + r.ratio + ' : 1</td></tr>').join('') + '</tbody></table>';
    };
    const apply = r => {
        const d = pv.contentDocument; if (!d || !d.documentElement) return;
        const style = d.getElementById('theme-vars'); if (style) style.textContent = r.css;
        const font = d.getElementById('theme-font'); if (font && font.href !== r.font) font.href = r.font;
        Object.entries(r.attrs).forEach(([k, v]) => d.documentElement.setAttribute(k, v));
        d.documentElement.setAttribute('data-theme', document.querySelector('input[name=pvMode]:checked').value);
        last = r;
    };
    const refresh = () => { clearTimeout(timer); timer = setTimeout(async () => {
        try { const res = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, body: data() }); if (!res.ok) return; const r = await res.json(); apply(r); paintReport(r.report); } catch (e) { /* the preview just keeps the last look */ }
    }, 180); };

    form.addEventListener('input', refresh); form.addEventListener('change', refresh);
    pv.addEventListener('load', () => { if (last) apply(last); else refresh(); });

    document.querySelectorAll('.preset-btn').forEach(b => b.addEventListener('click', () => {
        document.getElementById('primary').value = b.dataset.primary; document.getElementById('accent').value = b.dataset.accent;
        form.querySelector('input[name=tone][value=' + b.dataset.tone + ']').checked = true; document.getElementById('preset').value = b.dataset.preset;
        document.getElementById('dark_own').checked = false; document.getElementById('darkOwn').classList.add('d-none'); refresh();
    }));
    ['primary', 'accent', 'primary_dark', 'accent_dark'].forEach(id => document.getElementById(id).addEventListener('input', () => { document.getElementById('preset').value = 'custom'; }));
    form.querySelectorAll('input[name=tone]').forEach(i => i.addEventListener('change', () => { document.getElementById('preset').value = 'custom'; }));
    document.getElementById('dark_own').addEventListener('change', e => document.getElementById('darkOwn').classList.toggle('d-none', !e.target.checked));
    document.getElementById('glass_intensity').addEventListener('input', e => { document.getElementById('gi').textContent = e.target.value + '%'; });
    document.querySelectorAll('input[name=pvMode]').forEach(r => r.addEventListener('change', () => { const d = pv.contentDocument; if (d) d.documentElement.setAttribute('data-theme', r.value); }));
    document.querySelectorAll('input[name=pvSize]').forEach(r => r.addEventListener('change', () => { pv.style.width = r.value === 'mobile' ? '390px' : '100%'; }));
    refresh();
})();
</script>
@endpush
