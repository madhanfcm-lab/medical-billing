@extends('portal.layout')
@section('title', 'Bills & payments')
@section('content')
<h1 class="portal-h">Bills &amp; payments</h1>
<p class="portal-sub">Your bills and what you have paid.</p>
<div class="portal-head"><h2>Bills</h2></div>
@forelse ($invoices as $i)
    <a class="prow" href="{{ route('portal.bill', $i->id) }}"><div><b>{{ $i->invoice_number }}</b><span>{{ format_date($i->invoice_date) }} · Total {{ money($i->grand_total) }} · Paid {{ money($i->paid_amount) }}@if ((float) $i->balance_amount > 0 && ! $i->isCancelled()) · Due {{ money($i->balance_amount) }}@endif</span></div><span class="badge-s {{ $i->isCancelled() ? 'x' : ((float) $i->balance_amount > 0 ? 'w' : 'g') }}">{{ $i->status->label() }}</span></a>
@empty<p class="portal-empty">No bills yet.</p>@endforelse
<div style="margin:16px 0 28px">{{ $invoices->links() }}</div>
<div class="portal-head"><h2>Recent payments</h2></div>
@forelse ($payments as $p)
    <div class="prow static"><div><b>{{ money($p->amount) }}</b><span>{{ format_date($p->payment_date) }} · {{ $p->mode->label() }}@if ($p->invoice) · {{ $p->invoice->invoice_number }}@endif · Receipt {{ $p->receipt_number }}</span></div></div>
@empty<p class="portal-empty">No payments yet.</p>@endforelse
@endsection
