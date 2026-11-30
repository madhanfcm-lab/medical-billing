<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex">
    <title>{{ __('Treatment estimate · :v1', ['v1' => $patient->name]) }}</title>
    @php $pdf = false; @endphp
    @include('partials.doc-style')
</head>
<body>
<div class="toolbar"><button onclick="window.print()">{{ __('Print') }}</button></div>
<div class="sheet">
    @include('partials.doc-header', ['branch' => $plan->branch, 'docTitle' => 'TREATMENT ESTIMATE', 'docMeta' => format_date($plan->created_at)])

    <table style="margin-bottom:12px"><tr>
        <td class="box" style="width:50%"><div class="muted">{{ __('Patient') }}</div><strong>{{ $patient->name }}</strong><br>{{ __('UHID: :v1 · :v2, :v3', ['v1' => $patient->uhid, 'v2' => $patient->age_label, 'v3' => $patient->gender->label()]) }}<br>{{ __('Phone: :v1', ['v1' => $patient->phone]) }}</td>
        <td style="width:3%"></td>
        <td class="box" style="width:47%"><div class="muted">{{ __('Doctor') }}</div><strong>{{ $plan->doctor->name }}</strong></td>
    </tr></table>

    <p><strong>{{ $plan->title }}</strong></p>
    <table style="width:100%;border-collapse:collapse"><thead><tr style="border-bottom:2px solid #333"><th style="text-align:left;padding:6px 0">{{ __('Procedure') }}</th><th style="text-align:right">{{ __('Qty') }}</th><th style="text-align:right">{{ __('Amount') }}</th></tr></thead><tbody>
    @foreach ($plan->items->where('status', '!=', \App\Enums\CarePlanItemStatus::Cancelled) as $i)
        <tr style="border-bottom:1px solid #ddd"><td style="padding:6px 0">{{ $i->description }}@if ((float) $i->gst_percent > 0) <span class="muted">({{ __('incl. :v1% GST', ['v1' => (float) $i->gst_percent]) }})</span>@endif</td><td style="text-align:right">{{ $i->quantity }}</td><td style="text-align:right">{{ money($i->total()) }}</td></tr>
    @endforeach
    </tbody><tfoot><tr><td colspan="2" style="text-align:right;padding-top:10px"><strong>{{ __('Estimate') }}</strong></td><td style="text-align:right;padding-top:10px"><strong>{{ money($totals['estimate']) }}</strong></td></tr></tfoot></table>
    @if ($plan->notes)<p style="margin-top:12px"><strong>{{ __('Notes:') }}</strong><br>{!! nl2br(e($plan->notes)) !!}</p>@endif
    <p class="muted" style="margin-top:18px">{{ __('This is an estimate, not a bill. Amounts may change if the plan changes.') }}</p>
    <div style="margin-top:48px; text-align:right"><div style="display:inline-block; border-top:1px solid #333; padding-top:4px; min-width:180px">{{ $plan->doctor->name }}</div></div>
</div>
</body>
</html>
