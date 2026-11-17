@php
    $org = $payment->organization;
    $me = config('clinic.platform');
    $billTo = \App\Models\Setting::get('hospital_address', null, $org->id);
    $gstin = \App\Models\Setting::get('hospital_gstin', null, $org->id);
    $branchesCount = (int) $org->max_branches;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $payment->invoice_number }}</title>
    @include('partials.doc-style')
</head>
<body>
@unless ($pdf)
    <div class="toolbar"><button onclick="window.print()">Print</button> <a href="{{ $pdfUrl }}">Download PDF</a></div>
@endunless
<div class="sheet">
    <table class="hdr"><tr>
        <td style="width:60%">
            <div class="clinic">{{ $me['name'] }}</div>
            @if ($me['address'])<div class="muted">{!! nl2br(e($me['address'])) !!}</div>@endif
            @if ($me['gstin'])<div class="muted">GSTIN: {{ $me['gstin'] }}</div>@endif
        </td>
        <td style="width:40%" class="title">INVOICE<div style="font-size:11px; color:#1d2b36; letter-spacing:0; font-weight:normal">{{ $payment->invoice_number }} · {{ format_date($payment->paid_on) }}</div></td>
    </tr></table>
    <hr style="border:0; border-top:2px solid #0f8b8d; margin:10px 0 12px">

    <table style="margin-bottom:12px"><tr>
        <td style="width:55%"><div class="muted">Billed to</div><strong>{{ $org->name }}</strong>
            @if ($billTo)<div>{!! nl2br(e($billTo)) !!}</div>@endif
            @if ($gstin)<div class="muted">GSTIN: {{ $gstin }}</div>@endif</td>
        <td class="r"><div class="stamp paid">PAID</div></td>
    </tr></table>

    <table class="items" style="margin-bottom:10px">
        <thead><tr><th>Description</th><th class="r">Amount</th></tr></thead>
        <tbody>
            <tr><td>Clinic management software subscription<br>
                <span class="muted">{{ $payment->months }} {{ \Illuminate\Support\Str::plural('month', $payment->months) }}
                @if ($payment->covers_from): {{ format_date($payment->covers_from) }} to {{ format_date($payment->new_paid_until) }}@else: until {{ format_date($payment->new_paid_until) }}@endif
                · up to {{ $branchesCount }} {{ \Illuminate\Support\Str::plural('branch', $branchesCount) }}</span></td>
                <td class="r">{{ money($payment->taxable_amount) }}</td></tr>
        </tbody>
    </table>
    <table class="totals" style="width:55%; margin-left:auto">
        @if ((float) $payment->gst_percent > 0)
            <tr><td>Taxable value</td><td class="r">{{ money($payment->taxable_amount) }}</td></tr>
            <tr><td>GST @ {{ rtrim(rtrim(number_format((float) $payment->gst_percent, 2), '0'), '.') }}%</td><td class="r">{{ money($payment->gst_amount) }}</td></tr>
        @endif
        <tr class="grand"><td>Total received</td><td class="r">{{ money($payment->amount) }}</td></tr>
    </table>
    <p class="muted" style="margin-top:10px">Received by {{ $payment->mode_label }}@if ($payment->reference) · Ref: {{ $payment->reference }}@endif on {{ format_date($payment->paid_on) }}. {{ \App\Support\AmountInWords::rupees($payment->amount) }}</p>
    <div class="foot">Thank you for choosing {{ $me['name'] }}.</div>
</div>
</body>
</html>
