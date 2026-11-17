@extends('portal.layout')
@section('title', 'Bill '.$invoice->invoice_number)
@section('content')
<p class="portal-back"><a href="{{ route('portal.bills') }}"><i class="bi bi-arrow-left"></i> All bills</a></p>
<h1 class="portal-h">Bill {{ $invoice->invoice_number }}</h1>
<p class="portal-sub">{{ format_date($invoice->invoice_date) }}@if ($invoice->doctor) · {{ $invoice->doctor->name }}@endif · <span class="badge-s {{ $invoice->isCancelled() ? 'x' : ((float) $invoice->balance_amount > 0 ? 'w' : 'g') }}">{{ $invoice->status->label() }}</span></p>
@if ($invoice->isCancelled())<p class="notice" style="margin-bottom:20px">This bill was cancelled{{ $invoice->cancel_reason ? ': '.$invoice->cancel_reason : '' }}.</p>@endif
<div class="ptable-wrap"><table class="ptable">
    <thead><tr><th>Treatment / service</th><th class="r">Qty</th><th class="r">Price</th><th class="r">Amount</th></tr></thead>
    <tbody>@foreach ($invoice->items as $it)<tr><td data-l="Treatment">{{ $it->description }}</td><td class="r" data-l="Qty">{{ $it->quantity }}</td><td class="r" data-l="Price">{{ money($it->unit_price) }}</td><td class="r" data-l="Amount">{{ money($it->line_total) }}</td></tr>@endforeach</tbody>
</table></div>
<div class="ptotals">
    <div><span>Subtotal</span><b>{{ money($invoice->subtotal) }}</b></div>
    @if ((float) $invoice->discount_amount > 0)<div><span>Discount</span><b>− {{ money($invoice->discount_amount) }}</b></div>@endif
    @if ((float) $invoice->tax_amount > 0)<div><span>Tax</span><b>{{ money($invoice->tax_amount) }}</b></div>@endif
    <div class="t"><span>Total</span><b>{{ money($invoice->grand_total) }}</b></div>
    <div><span>Paid</span><b>{{ money($invoice->paid_amount) }}</b></div>
    @unless ($invoice->isCancelled())<div class="t"><span>Balance due</span><b>{{ money($invoice->balance_amount) }}</b></div>@endunless
</div>
@if ($payments->isNotEmpty())
    <div class="portal-head" style="margin-top:28px"><h2>Payments on this bill</h2></div>
    @foreach ($payments as $p)<div class="prow static"><div><b>{{ money($p->amount) }}</b><span>{{ format_date($p->payment_date) }} · {{ $p->mode->label() }} · Receipt {{ $p->receipt_number }}</span></div></div>@endforeach
@endif
@endsection
