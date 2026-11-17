@extends('layouts.app')
@section('title', __('Subscription'))
@section('subtitle', __('What you pay for, until when you are covered, how to pay, and your invoices.'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('Subscription') }}</li>@endsection

@section('content')
@php
    $labels = ['unlimited' => ['bg-secondary', 'No charge'], 'trial' => ['bg-info text-dark', 'Free trial'], 'active' => ['bg-success', 'Paid up'], 'grace' => ['bg-warning text-dark', 'Payment due'], 'readonly' => ['bg-danger', 'Read-only'], 'suspended' => ['bg-secondary', 'Suspended']];
    [$cls, $label] = $labels[$state];
@endphp
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100"><div class="card-header d-flex justify-content-between align-items-center"><span>{{ __('Your plan') }}</span><span class="badge {{ $cls }}">{{ $label }}</span></div>
        <div class="card-body">
            <dl class="row mb-0 detail-list">
                <dt class="col-sm-5">{{ __('Branches included') }}</dt><dd class="col-sm-7">{{ $org->max_branches >= 1000 ? 'Unlimited' : $org->max_branches }} <span class="text-muted">{{ __('(:v1 in use)', ['v1' => $branches]) }}</span></dd>
                <dt class="col-sm-5">{{ __('Price') }}</dt><dd class="col-sm-7">{{ __(':v1 per branch per month', ['v1' => money($org->pricePerBranch())]) }}</dd>
                <dt class="col-sm-5">{{ __('Monthly total') }}</dt><dd class="col-sm-7 fw-semibold">{{ money($org->monthlyAmount()) }}</dd>
                <dt class="col-sm-5">{{ $state === 'trial' ? __('Trial ends') : __('Paid until') }}</dt>
                <dd class="col-sm-7">@if ($org->coveredUntil()){{ format_date($org->coveredUntil()) }} <span class="text-muted">({{ $days >= 0 ? $days.' days left' : abs($days).' days ago' }})</span>@else — @endif</dd>
            </dl>
            @if (in_array($state, ['grace', 'readonly'], true))
                <div class="alert alert-{{ $state === 'readonly' ? 'danger' : 'warning' }} mt-3 mb-0 small">
                    @if ($state === 'readonly'){{ __('Your subscription ended and the system is read-only: you can view and print, but not add anything. Paying below restores it at once.') }}
                    @else {{ __('Your subscription has ended. Please pay to avoid the system becoming read-only after :v1 days.', ['v1' => $org->grace_days]) }} @endif
                </div>
            @endif
        </div></div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100"><div class="card-header">{{ __('Pay') }}</div><div class="card-body">
            @if ($online)
                <div class="fw-semibold mb-2">{{ __('Pay online (UPI, card, net banking)') }}</div>
                <div class="d-flex flex-wrap gap-2 mb-2" id="payChoices">
                    @foreach ($choices as $months => $amount)
                        <button type="button" class="btn btn-outline-success js-pay" data-months="{{ $months }}">{{ $months }} {{ \Illuminate\Support\Str::plural('month', $months) }} · {{ money($amount) }}</button>
                    @endforeach
                </div>
                <div class="form-text mb-3">{{ __('You are covered immediately and an invoice is sent to your e-mail.') }}</div>
                <hr>
            @endif
            <div class="fw-semibold mb-1">{{ __('Pay us directly (cash, UPI, bank transfer, cheque)') }}</div>
            @if ($instructions)<div class="small" style="white-space:pre-line">{{ $instructions }}</div>@endif
            <div class="small text-muted mt-1">{{ __('Once we receive it we record it here and you are covered from that moment.') }} @if ($contact){{ __('Contact: :v1.', ['v1' => $contact]) }}@endif</div>
        </div></div>
    </div>

    <div class="col-12">
        <div class="card"><div class="card-header">{{ __('Payments and invoices') }}</div><div class="card-body p-0">
            <table class="table align-middle mb-0">
                <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Invoice') }}</th><th>{{ __('Covers') }}</th><th>{{ __('How') }}</th><th class="text-end">{{ __('Amount') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($payments as $p)
                    <tr><td>{{ format_date($p->paid_on) }}</td><td>{{ $p->invoice_number }}</td>
                        <td>{{ __(':v1 :v2 · until :v3', ['v1' => $p->months, 'v2' => \Illuminate\Support\Str::plural('month', $p->months), 'v3' => format_date($p->new_paid_until)]) }}</td>
                        <td>{{ $p->mode_label }}{{ $p->reference && $p->source !== 'online' ? ' · '.$p->reference : '' }}</td><td class="text-end">{{ money($p->amount) }}</td>
                        <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ route('subscription.invoice', $p) }}"><i class="bi bi-eye"></i></a>
                            <a class="btn btn-sm btn-outline-danger" href="{{ route('subscription.invoice.pdf', $p) }}"><i class="bi bi-file-earmark-pdf"></i></a></td></tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">{{ __('No payments yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div></div>
    </div>
</div>
@endsection

@if ($online)
@push('scripts')
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
$('.js-pay').on('click', function () {
    const $b = $(this).prop('disabled', true);
    $.post(@json(route('subscription.pay')), { months: $b.data('months') }).done(o => {
        new Razorpay({
            key: o.key, order_id: o.order_id, amount: o.amount, currency: 'INR', name: o.name, description: o.description, prefill: o.prefill, theme: { color: '#0f8b8d' },
            handler: r => $.post(@json(route('subscription.verify')), r).done(d => { toastr.success(d.message); setTimeout(() => location.href = d.redirect, 800); })
                .fail(x => toastr.error((x.responseJSON && x.responseJSON.message) || 'Could not confirm the payment.')),
            modal: { ondismiss: () => $b.prop('disabled', false) },
        }).open();
    }).fail(x => { toastr.error((x.responseJSON && x.responseJSON.message) || 'Could not start the payment.'); $b.prop('disabled', false); });
});
</script>
@endpush
@endif
