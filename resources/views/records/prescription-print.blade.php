<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex">
    <title>Prescription · {{ $patient->name }}</title>
    @php $pdf = false; @endphp
    @include('partials.doc-style')
</head>
<body>
<div class="toolbar"><button onclick="window.print()">Print</button></div>
<div class="sheet">
    @include('partials.doc-header', ['branch' => $rx->branch, 'docTitle' => 'PRESCRIPTION', 'docMeta' => format_date($rx->prescribed_on)])

    <table style="margin-bottom:12px"><tr>
        <td class="box" style="width:50%">
            <div class="muted">Patient</div>
            <strong>{{ $patient->name }}</strong><br>
            UHID: {{ $patient->uhid }} · {{ $patient->age_label }}, {{ $patient->gender->label() }}<br>
            Phone: {{ $patient->phone }}
        </td>
        <td style="width:3%"></td>
        <td class="box" style="width:47%">
            <div class="muted">Doctor</div>
            <strong>{{ $rx->doctor?->name ?? '—' }}</strong>@if ($rx->doctor?->qualifications)<br>{{ $rx->doctor->qualifications }}@endif
            @if ($patient->allergies)<div style="margin-top:6px"><strong>Allergies:</strong> {{ $patient->allergies }}</div>@endif
        </td>
    </tr></table>

    @if ($rx->diagnosis)<p><strong>Diagnosis:</strong> {{ $rx->diagnosis }}</p>@endif

    <table class="items">
        <thead><tr><th style="width:5%">#</th><th>Medicine</th><th>Dose</th><th>Frequency</th><th>Duration</th><th>Instructions</th></tr></thead>
        <tbody>
        @foreach ($rx->items as $item)
            <tr><td>{{ $loop->iteration }}</td><td><strong>{{ $item->drug }}</strong></td><td>{{ $item->dosage }}</td><td>{{ $item->frequency }}</td><td>{{ $item->duration }}</td><td>{{ $item->instructions }}</td></tr>
        @endforeach
        </tbody>
    </table>

    @if ($rx->advice)<p style="margin-top:12px"><strong>Advice:</strong><br>{!! nl2br(e($rx->advice)) !!}</p>@endif

    <div style="margin-top:48px; text-align:right"><div style="display:inline-block; border-top:1px solid #333; padding-top:4px; min-width:180px">{{ $rx->doctor?->name ?? 'Doctor' }}</div></div>
</div>
</body>
</html>
