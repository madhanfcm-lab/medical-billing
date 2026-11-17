@extends('portal.layout')
@section('title', __('Bills & payments'))
@section('content')
<h1 class="portal-h">{{ __('Bills & payments') }}</h1>
<p class="portal-sub">{{ __('Your bills and what you have paid.') }}</p>
<div class="portal-head"><h2>{{ __('Bills') }}</h2></div>
@forelse ($invoices as $i)
    <a class="prow" href="{{ route('portal.bill', $i->id) }}"><div><b>{{ $i->invoice_number }}</b><span>{{ __(':v1 · Total :v2 · Paid :v3', ['v1' => format_date($i->invoice_date), 'v2' => money($i->grand_total), 'v3' => money($i->paid_amount)]) }}@if ((float) $i->balance_amount > 0 && ! $i->isCancelled()) {{ __('· Due :v1', ['v1' => money($i->balance_amount)]) }}@endif</span></div><span class="badge-s {{ $i->isCancelled() ? 'x' : ((float) $i->balance_amount > 0 ? 'w' : 'g') }}">{{ $i->status->label() }}</span></a>
@empty<p class="portal-empty">{{ __('No bills yet.') }}</p>@endforelse
<div style="margin:16px 0 28px">{{ $invoices->links() }}</div>
<div class="portal-head"><h2>{{ __('Recent payments') }}</h2></div>
@forelse ($payments as $p)
    <div class="prow static"><div><b>{{ money($p->amount) }}</b><span>{{ format_date($p->payment_date) }} · {{ $p->mode->label() }}@if ($p->invoice) · {{ $p->invoice->invoice_number }}@endif {{ __('· Receipt :v1', ['v1' => $p->receipt_number]) }}</span></div></div>
@empty<p class="portal-empty">{{ __('No payments yet.') }}</p>@endforelse
@endsection
