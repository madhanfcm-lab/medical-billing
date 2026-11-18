{{--
    A consultation's recorded values, read-only (the reading page and the print/PDF document). Only what has a value is shown.
    Params: $template, $consultation, optional $print (true on the document: plain tables, no cards), optional $onlySection.
--}}
@php
    $print = $print ?? false;
    $data = $consultation->data ?? [];
    $any = false;
@endphp
@foreach ($template->sections() as $section)
    @php
        $rows = [];   // [label, text]
        $tables = [];  // repeating rows fields: [label, headings, lines]
        foreach ($section['fields'] as $item) {
            if (! empty($item['paired'])) {
                $cells = collect($item['cells'])->map(fn ($c) => $template->display($c, $data[$c['key']] ?? null));
                if ($cells->filter()->isNotEmpty()) {
                    $rows[] = [$item['label'], $cells->map(fn ($v, $i) => ($item['cells'][$i]['suffix'] === 'r' ? 'R' : 'L').': '.($v ?? '—'))->implode('   ')];
                }
            } elseif (($item['type'] ?? '') === 'rows') {
                $lines = $data[$item['key']] ?? [];
                if ($lines !== []) {
                    $tables[] = [$item['label'], $item['rows'], $lines];
                }
            } else {
                $text = $template->display($item, $data[$item['key']] ?? null);
                if ($text !== null) {
                    $rows[] = [$item['label'], $text, ($item['type'] ?? '') === 'textarea'];
                }
            }
        }
        $any = $any || $rows !== [] || $tables !== [];
    @endphp
    @if ($rows !== [] || $tables !== [])
        @if ($print)
            <h3 class="cons-h">{{ __($section['title']) }}</h3>
            <table class="cons-values">
                @foreach ($rows as $r)
                    <tr><td class="cons-k">{{ __($r[0]) }}</td><td>{!! nl2br(e($r[1])) !!}</td></tr>
                @endforeach
            </table>
            @foreach ($tables as $t)
                <div class="cons-k" style="margin-top:6px">{{ __($t[0]) }}</div>
                <table class="items"><thead><tr>@foreach ($t[1] as $sub)<th>{{ __($sub['label']) }}</th>@endforeach</tr></thead><tbody>
                    @foreach ($t[2] as $line)<tr>@foreach ($t[1] as $sub)<td>{{ $template->display($sub, $line[$sub['key']] ?? null) ?? '—' }}</td>@endforeach</tr>@endforeach
                </tbody></table>
            @endforeach
        @else
            <div class="card mb-3">
                <div class="card-header">{{ __($section['title']) }}</div>
                <div class="card-body">
                    @if ($rows !== [])
                        <dl class="row mb-0 consultation-values">
                            @foreach ($rows as $r)
                                <dt class="col-sm-3">{{ __($r[0]) }}</dt><dd class="col-sm-9 mb-2">{!! nl2br(e($r[1])) !!}</dd>
                            @endforeach
                        </dl>
                    @endif
                    @foreach ($tables as $t)
                        <div class="fw-semibold mt-2 mb-1">{{ __($t[0]) }}</div>
                        <div class="table-responsive"><table class="table table-sm mb-0">
                            <thead><tr>@foreach ($t[1] as $sub)<th>{{ __($sub['label']) }}</th>@endforeach</tr></thead>
                            <tbody>@foreach ($t[2] as $line)<tr>@foreach ($t[1] as $sub)<td>{{ $template->display($sub, $line[$sub['key']] ?? null) ?? '—' }}</td>@endforeach</tr>@endforeach</tbody>
                        </table></div>
                    @endforeach
                </div>
            </div>
        @endif
    @endif
@endforeach
@php $unknown = $template->unknownKeys($data); @endphp
@if ($unknown !== [])
    @if ($print)
        <h3 class="cons-h">{{ __('Recorded under an earlier template') }}</h3>
        <table class="cons-values">@foreach ($unknown as $k)<tr><td class="cons-k">{{ \Illuminate\Support\Str::headline($k) }}</td><td>{{ is_scalar($data[$k]) ? $data[$k] : json_encode($data[$k]) }}</td></tr>@endforeach</table>
    @else
        <div class="card mb-3">
            <div class="card-header">{{ __('Recorded under an earlier template') }}</div>
            <div class="card-body"><dl class="row mb-0 consultation-values">
                @foreach ($unknown as $k)<dt class="col-sm-3">{{ \Illuminate\Support\Str::headline($k) }}</dt><dd class="col-sm-9 mb-2">{{ is_scalar($data[$k]) ? $data[$k] : json_encode($data[$k]) }}</dd>@endforeach
            </dl></div>
        </div>
    @endif
@endif
@if (! $any && $unknown === [])
    @include('partials.empty', ['icon' => 'bi-clipboard2', 'text' => __('Nothing has been recorded in this consultation yet.')])
@endif
