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
    @include('partials.doc-header', ['branch' => $rx->branch, 'docTitle' => 'PRESCRIPTION', 'docMeta' => format_date($rx->prescribed_on)])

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
            @if ($patient->allergies)<div style="margin-top:6px"><strong>{{ __('Allergies:') }}</strong> {{ $patient->allergies }}</div>@endif
        </td>
    </tr></table>

    @if ($rx->diagnosis)<p><strong>{{ __('Diagnosis:') }}</strong> {{ $rx->diagnosis }}</p>@endif

    <table class="items">
        <thead><tr><th style="width:5%">#</th><th>{{ __('Medicine') }}</th><th>{{ __('Dose') }}</th><th>{{ __('Frequency') }}</th><th>{{ __('Duration') }}</th><th>{{ __('Instructions') }}</th></tr></thead>
        <tbody>
        @foreach ($rx->items as $item)
            <tr><td>{{ $loop->iteration }}</td><td><strong>{{ $item->drug }}</strong></td><td>{{ $item->dosage }}</td><td>{{ $item->frequency }}</td><td>{{ $item->duration }}</td><td>{{ $item->instructions }}</td></tr>
        @endforeach
        </tbody>
    </table>

    @if ($rx->advice)<p style="margin-top:12px"><strong>{{ __('Advice:') }}</strong><br>{!! nl2br(e($rx->advice)) !!}</p>@endif

    <div style="margin-top:48px; text-align:right"><div style="display:inline-block; border-top:1px solid #333; padding-top:4px; min-width:180px">{{ $rx->doctor?->name ?? 'Doctor' }}</div></div>
</div>
</body>
</html>
