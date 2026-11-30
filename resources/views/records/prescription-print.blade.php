<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex">
    <title>{{ __('Prescription · :v1', ['v1' => $patient->name]) }}</title>
    @php $pdf = false; @endphp
    @include('partials.doc-style')
</head>
<body>
<div class="toolbar"><button onclick="window.print()">{{ __('Print') }}</button></div>
<div class="sheet">
    @include('partials.doc-header', ['branch' => $rx->branch, 'docTitle' => 'PRESCRIPTION', 'docMeta' => format_date($rx->prescribed_on).($rx->version > 1 ? ' · '.__('version :v1', ['v1' => $rx->version]) : '')])

    @if ($rx->isDraft())
        <div style="border:2px dashed #b45309;color:#b45309;padding:6px 10px;margin-bottom:10px;font-weight:bold">{{ __('DRAFT: not final and not valid until the doctor finalizes it.') }}</div>
    @elseif ($rx->isSuperseded())
        <div style="border:2px solid #b91c1c;color:#b91c1c;padding:6px 10px;margin-bottom:10px;font-weight:bold">{{ __('SUPERSEDED: this prescription was corrected.') }}@if ($replacement) {{ __('Use version :v1 of :v2.', ['v1' => $replacement->version, 'v2' => format_date($replacement->prescribed_on)]) }}@endif</div>
    @elseif ($rx->version > 1)
        <div class="muted" style="margin-bottom:8px">{{ __('Corrected prescription (version :v1) replacing the one of :v2.', ['v1' => $rx->version, 'v2' => $rx->supersedes ? format_date($rx->supersedes->prescribed_on) : '—']) }}</div>
    @endif

    <table style="margin-bottom:12px"><tr>
        <td class="box" style="width:50%">
            <div class="muted">{{ __('Patient') }}</div>
            <strong>{{ $patient->name }}</strong><br>
            {{ __('UHID: :v1 · :v2, :v3', ['v1' => $patient->uhid, 'v2' => $patient->age_label, 'v3' => $patient->gender->label()]) }}<br>
            {{ __('Phone: :v1', ['v1' => $patient->phone]) }}
        </td>
        <td style="width:3%"></td>
        <td class="box" style="width:47%">
            <div class="muted">{{ __('Doctor') }}</div>
            <strong>{{ $rx->doctor?->name ?? '—' }}</strong>@if ($rx->doctor?->qualifications)<br>{{ $rx->doctor->qualifications }}@endif
            @if ($patient->allergyState() === 'recorded')<div style="margin-top:6px"><strong>{{ __('Allergies:') }}</strong> {{ $patient->allergies }}</div>
            @elseif ($patient->allergyState() === 'none_known')<div style="margin-top:6px">{{ __('No known allergies') }}</div>@endif
        </td>
    </tr></table>

    @if ($rx->diagnosis)<p><strong>{{ __('Diagnosis:') }}</strong> {{ $rx->diagnosis }}</p>@endif

    <table class="items">
        <thead><tr><th style="width:4%">#</th><th>{{ __('Medicine') }}</th><th>{{ __('Route') }}</th><th>{{ __('Dose') }}</th><th>{{ __('Frequency') }}</th><th>{{ __('Duration') }}</th><th>{{ __('Qty') }}</th><th>{{ __('Instructions') }}</th></tr></thead>
        <tbody>
        @foreach ($rx->items as $item)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td><strong>{{ $item->drug }}</strong></td>
                <td>{{ $item->route ? __(config('prescribing.routes.'.$item->route, $item->route)) : '' }}</td>
                <td>{{ $item->dosage }}</td>
                <td>{{ $item->frequency }}@if ($item->timing)<br><span class="muted">{{ __(config('prescribing.timings.'.$item->timing, $item->timing)) }}</span>@endif</td>
                <td>{{ $item->duration }}@if ($item->start_date)<br><span class="muted">{{ __('from :v1', ['v1' => format_date($item->start_date)]) }}</span>@endif</td>
                <td>@if ($item->quantity !== null){{ rtrim(rtrim(number_format($item->quantity, 2, '.', ''), '0'), '.') }} {{ $item->quantity_unit ? __(config('prescribing.units.'.$item->quantity_unit, $item->quantity_unit)) : '' }}@endif @if ($item->refills)<br><span class="muted">{{ __(':v1 refill(s)', ['v1' => $item->refills]) }}</span>@endif</td>
                <td>{{ $item->instructions }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @if ($rx->advice)<p style="margin-top:12px"><strong>{{ __('Advice:') }}</strong><br>{!! nl2br(e($rx->advice)) !!}</p>@endif

    <div style="margin-top:48px; text-align:right"><div style="display:inline-block; border-top:1px solid #333; padding-top:4px; min-width:180px">{{ $rx->doctor?->name ?? 'Doctor' }}</div></div>
</div>
</body>
</html>
