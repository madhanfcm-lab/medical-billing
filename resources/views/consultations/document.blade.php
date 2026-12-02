<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex">
    <title>{{ $spectacle ? __('Spectacle prescription · :v1', ['v1' => $patient->name]) : $template->title().' · '.$patient->name }}</title>
    @include('partials.doc-style')
    <style>
        .cons-h { font-size: 12px; text-transform: uppercase; letter-spacing: .5px; color: #475569; border-bottom: 1px solid #d9e2e8; padding-bottom: 3px; margin: 14px 0 6px; }
        .cons-values td { padding: 3px 6px 3px 0; vertical-align: top; }
        .cons-values .cons-k, .cons-k { width: 28%; color: #6b7c8a; }
        .spec td, .spec th { border: 1px solid #cbd5e1; padding: 7px 9px; text-align: center; }
        .spec th { background: #f1f5f9; font-size: 10px; text-transform: uppercase; }
    </style>
</head>
<body>
@php
    $data = $consultation->data ?? [];
    $fmt = fn ($key, $suffix) => $template->display($template->field($key.'_'.$suffix) ?? ['type' => 'text'], $data[$key.'_'.$suffix] ?? null);
    $sign = function ($key, $suffix) use ($data) {
        $v = $data[$key.'_'.$suffix] ?? null;
        return $v === null ? '—' : ($v > 0 ? '+' : '').number_format((float) $v, 2);
    };
@endphp
@unless ($pdf)<div class="toolbar"><button onclick="window.print()">{{ __('Print') }}</button></div>@endunless
<div class="sheet">
    @include('partials.doc-header', ['branch' => $visit->branch, 'docTitle' => $spectacle ? 'SPECTACLE PRESCRIPTION' : strtoupper($template->specialty->label()).' CONSULTATION', 'docMeta' => format_date($visit->visit_date)])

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
            <strong>{{ $visit->doctor?->name ?? '—' }}</strong>@if ($visit->doctor?->qualifications)<br>{{ $visit->doctor->qualifications }}@endif
            @if ($patient->allergies)<div style="margin-top:6px"><strong>{{ __('Allergies:') }}</strong> {{ $patient->allergies }}</div>@endif
        </td>
    </tr></table>

    @if ($spectacle)
        <table class="spec" style="margin-bottom:10px">
            <thead><tr><th></th><th>{{ __('Sphere') }}</th><th>{{ __('Cylinder') }}</th><th>{{ __('Axis') }}</th><th>{{ __('Near add') }}</th></tr></thead>
            <tbody>
                @foreach (['r' => 'Right eye', 'l' => 'Left eye'] as $s => $eye)
                    <tr><th style="text-align:left">{{ __($eye) }}</th><td>{{ $sign('spec_sph', $s) }}</td><td>{{ $sign('spec_cyl', $s) }}</td><td>{{ isset($data['spec_axis_'.$s]) ? $data['spec_axis_'.$s].'°' : '—' }}</td><td>{{ isset($data['spec_add_'.$s]) ? '+'.number_format((float) $data['spec_add_'.$s], 2) : '—' }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <table class="cons-values">
            @if (isset($data['spec_pd']))<tr><td class="cons-k">{{ __('Pupillary distance') }}</td><td>{{ $template->display($template->field('spec_pd'), $data['spec_pd']) }}</td></tr>@endif
            @if (isset($data['spec_lens']))<tr><td class="cons-k">{{ __('Lens type') }}</td><td>{{ $template->display($template->field('spec_lens'), $data['spec_lens']) }}</td></tr>@endif
            @if (isset($data['spec_notes']))<tr><td class="cons-k">{{ __('Notes') }}</td><td>{!! nl2br(e($data['spec_notes'])) !!}</td></tr>@endif
            @if (isset($data['spec_review_date']))<tr><td class="cons-k">{{ __('Review on') }}</td><td>{{ format_date($data['spec_review_date']) }}</td></tr>@endif
        </table>
        @if (! collect(['spec_sph_r', 'spec_sph_l', 'spec_cyl_r', 'spec_cyl_l', 'spec_add_r', 'spec_add_l'])->contains(fn ($k) => isset($data[$k])))
            <p class="muted">{{ __('No spectacle power has been recorded in this consultation.') }}</p>
        @endif
    @else
        @include('consultations._values', ['template' => $template, 'consultation' => $consultation, 'print' => true])
        @include('consultations._diagnoses-values', ['consultation' => $consultation, 'print' => true])

        @if ($prescriptions->isNotEmpty())
            <h3 class="cons-h">{{ __('Prescriptions for this visit') }}</h3>
            @foreach ($prescriptions as $rx)
                <table class="items" style="margin-bottom:8px">
                    <thead><tr><th>{{ __('Medicine') }}</th><th>{{ __('Dose') }}</th><th>{{ __('Frequency') }}</th><th>{{ __('Duration') }}</th><th>{{ __('Instructions') }}</th></tr></thead>
                    <tbody>@foreach ($rx->items as $item)<tr><td><strong>{{ $item->drug }}</strong></td><td>{{ $item->dosage }}</td><td>{{ $item->frequency }}</td><td>{{ $item->duration }}</td><td>{{ $item->instructions }}</td></tr>@endforeach</tbody>
                </table>
            @endforeach
        @endif
    @endif

    @if (! $consultation->isFinal())<p class="muted" style="margin-top:12px">{{ __('Draft: this consultation has not been finalized.') }}</p>@endif
    <div style="margin-top:48px; text-align:right"><div style="display:inline-block; border-top:1px solid #333; padding-top:4px; min-width:180px">{{ $visit->doctor?->name ?? __('Doctor') }}</div></div>
</div>
</body>
</html>
