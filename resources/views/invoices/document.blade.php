<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->invoice_number }}</title>
    @include('partials.doc-style')
</head>
<body>
@unless ($pdf)
    <div class="toolbar"><button onclick="window.print()">{{ __('Print') }}</button> <a href="{{ route('invoices.pdf', $invoice) }}">{{ __('Download PDF') }}</a></div>
@endunless
<div class="sheet">
    @include('partials.doc-header', ['branch' => $invoice->branch, 'docTitle' => 'INVOICE', 'docMeta' => $invoice->invoice_number.' · '.format_date($invoice->invoice_date)])

    <table style="margin-bottom:12px"><tr>
        <td class="box" style="width:50%">
            <div class="muted">{{ __('Billed to') }}</div>
            <strong>{{ $invoice->patient->name }}</strong><br>
            {{ __('UHID: :v1 · :v2, :v3', ['v1' => $invoice->patient->uhid, 'v2' => $invoice->patient->age_label, 'v3' => $invoice->patient->gender->label()]) }}<br>
            {{ __('Phone: :v1', ['v1' => $invoice->patient->phone]) }}
            @if ($invoice->patient->address)<br>{{ $invoice->patient->address }}@endif
        </td>
        <td style="width:3%"></td>
        <td class="box" style="width:47%">
            <div class="muted">{{ __('Details') }}</div>
            {{ __('Doctor: :v1', ['v1' => $invoice->doctor?->name ?? '—']) }}<br>
            {{ __('Invoice date: :v1', ['v1' => format_date($invoice->invoice_date)]) }}<br>
            {{ __('Status:') }} <strong>{{ $invoice->status->label() }}</strong>
        </td>
    </tr></table>

    <table class="items">
        <thead><tr><th style="width:5%">#</th><th>{{ __('Description') }}</th><th class="r">{{ __('Qty') }}</th><th class="r">{{ __('Rate') }}</th><th class="r">{{ __('Disc.') }}</th><th class="r">{{ __('GST') }}</th><th class="r">{{ __('Amount') }}</th></tr></thead>
        <tbody>
        @foreach ($invoice->items as $item)
            <tr>
                <td>{{ $loop->iteration }}</td><td>{{ $item->description }}@if ($item->hsn_sac)<div class="muted" style="font-size:10px">{{ __('HSN/SAC: :v1', ['v1' => $item->hsn_sac]) }}</div>@endif</td><td class="r">{{ $item->quantity }}</td>
                <td class="r">{{ money($item->unit_price) }}</td><td class="r">{{ money($item->discount_amount) }}</td>
                <td class="r">{{ rtrim(rtrim($item->gst_percent, '0'), '.') }}%</td><td class="r">{{ money($item->line_total) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table style="margin-top:10px"><tr>
        <td style="width:52%; vertical-align:top">
            <div class="muted">{{ __('Amount in words') }}</div>
            <div>{{ \App\Support\AmountInWords::rupees($invoice->grand_total) }}</div>
            @if ($invoice->notes)<div class="muted" style="margin-top:8px">{{ __('Notes') }}</div><div>{{ $invoice->notes }}</div>@endif
            <div style="margin-top:14px">
                @if ($invoice->isCancelled())<span class="stamp">{{ __('CANCELLED') }}</span>
                @elseif ($invoice->status === \App\Enums\InvoiceStatus::Paid)<span class="stamp paid">{{ __('PAID') }}</span>
                @else<span class="stamp due">{{ __('DUE :v1', ['v1' => money($invoice->balance_amount)]) }}</span>@endif
            </div>
        </td>
        <td style="width:48%; vertical-align:top">
            <table class="totals">
                <tr><td>{{ __('Subtotal') }}</td><td class="r">{{ money($invoice->subtotal) }}</td></tr>
                <tr><td>{{ __('Discount') }} @if ($invoice->discount_type === 'percent')({{ rtrim(rtrim($invoice->discount_value, '0'), '.') }}%)@endif</td><td class="r">− {{ money($invoice->discount_amount) }}</td></tr>
                <tr><td>{{ __('GST') }}</td><td class="r">{{ money($invoice->tax_amount) }}</td></tr>
                <tr class="grand"><td>{{ __('Grand total') }}</td><td class="r">{{ money($invoice->grand_total) }}</td></tr>
                <tr><td>{{ __('Paid') }}</td><td class="r">{{ money($invoice->paid_amount) }}</td></tr>
                <tr><td><strong>{{ __('Balance') }}</strong></td><td class="r"><strong>{{ money($invoice->balance_amount) }}</strong></td></tr>
            </table>
        </td>
    </tr></table>

    @include('invoices._tax_breakdown')

    @if ($invoice->payments->isNotEmpty())
        <div class="muted" style="margin-top:12px">{{ __('Payments received') }}</div>
        <table class="items">
            <thead><tr><th>{{ __('Receipt') }}</th><th>{{ __('Date') }}</th><th>{{ __('Mode') }}</th><th>{{ __('Reference') }}</th><th class="r">{{ __('Amount') }}</th></tr></thead>
            <tbody>
            @foreach ($invoice->payments as $p)
                <tr><td>{{ $p->receipt_number }}</td><td>{{ format_date($p->payment_date) }}</td><td>{{ $p->mode->label() }}</td><td>{{ $p->reference_no ?? '—' }}</td><td class="r">{{ money($p->amount) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif

    <div class="foot">{{ setting('invoice_footer') }}</div>
</div>
</body>
</html>
