@extends('layouts.app')
@section('title', $organization->name)
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('platform.organizations.index') }}">{{ __('Customers') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Edit') }}</li>
@endsection

@section('content')
@if (session('handover'))
    @php $h = session('handover'); $msg = "Hello {$h['name']},\n\nYour {$h['clinic']} account is ready.\n\nSign in: ".route('login')."\nE-mail: {$h['email']}\nPassword: {$h['password']}\n\nPlease sign in and change your password under My profile. Then add your doctors, services and staff under Setup."; @endphp
    <div class="card border-success mb-3" style="max-width:760px"><div class="card-header bg-success-subtle fw-semibold"><i class="bi bi-send-check me-1"></i>{{ __('Send this to the customer') }}</div>
        <div class="card-body">
            <textarea id="handover" class="form-control font-monospace" rows="9" readonly>{{ $msg }}</textarea>
            <div class="d-flex flex-wrap gap-2 mt-2 align-items-center">
                <button type="button" class="btn btn-success btn-sm" id="copyHandover"><i class="bi bi-clipboard me-1"></i>{{ __('Copy') }}</button>
                @if ($organization->users()->first()?->phone)<a class="btn btn-outline-success btn-sm" target="_blank" rel="noopener" href="{{ \App\Support\Whatsapp::link($organization->users()->orderBy('id')->first()->phone, $msg) }}"><i class="bi bi-whatsapp me-1"></i>{{ __('WhatsApp') }}</a>@endif
                <span class="text-muted small">{{ __('The password is shown only now. It is not stored anywhere you can read it again; use') }} <em>{{ __('Reset admin password') }}</em> {{ __('if it is lost.') }}</span>
            </div>
        </div></div>
@endif
@php [$stateClass, $stateLabel] = $states[$state]; $days = $organization->daysLeft(); @endphp
<div class="d-flex flex-wrap align-items-center gap-3 mb-3">
    <span class="badge fs-6 {{ $stateClass }}">{{ $stateLabel }}</span>
    <span class="text-muted">@switch($state)
        @case('active') {{ __('Paid until :v1 (:v2 days left)', ['v1' => format_date($organization->coveredUntil()), 'v2' => $days]) }} @break
        @case('trial') {{ __('Free trial until :v1 (:v2 days left)', ['v1' => format_date($organization->coveredUntil()), 'v2' => $days]) }} @break
        @case('grace') {{ __('Lapsed on :v1: reminder shown, becomes read-only after :v2 days', ['v1' => format_date($organization->coveredUntil()), 'v2' => $organization->grace_days]) }} @break
        @case('readonly') {{ __('Lapsed on :v1: read-only (they can view and print, not add)', ['v1' => format_date($organization->coveredUntil())]) }} @break
        @case('suspended') {{ __('Switched off by you: their staff cannot sign in') }} @break
        @default {{ __('Never charged: nothing is enforced for this clinic') }}
    @endswitch</span>
    <span class="ms-auto fw-semibold">{{ money($organization->monthlyAmount()) }} <span class="text-muted fw-normal">{{ __('a month · :v1 × :v2', ['v1' => $organization->max_branches, 'v2' => money($organization->pricePerBranch())]) }}</span></span>
</div>

@if ($isPlaceholder)
    <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2" role="alert">
        <span><span class="badge bg-warning text-dark me-1">{{ __('Setup pending') }}</span>{{ __('This is the empty starter clinic. It is not counted as a customer until it is set up.') }}</span>
        <a href="{{ route('platform.organizations.setup', $organization) }}" class="btn btn-warning btn-sm">{{ __('Set up this clinic') }}</a>
    </div>
@endif
<div class="card mb-3" style="max-width:760px"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <div class="fw-semibold">{{ __('Specialties') }}
            @if ($specialtyState === 'pending_review')<span class="badge bg-warning text-dark ms-1">{{ __('Needs review') }}</span>@elseif ($specialtyState === 'unconfirmed' || $specialtyState === 'unconfigured')<span class="badge bg-secondary ms-1">{{ __('Not chosen yet') }}</span>@endif</div>
        <div class="text-muted small">{{ $enabledSpecialties->isEmpty() ? __('None chosen yet: everything already available stays available.') : $enabledSpecialties->map->label()->implode(', ') }}</div>
    </div>
    <a href="{{ route('platform.organizations.specialties.edit', $organization) }}" class="btn btn-outline-secondary btn-sm">{{ __('Manage specialties') }}</a>
</div></div>

<div class="row g-3">
<div class="col-xl-7">
<form method="POST" action="{{ route('platform.organizations.update', $organization) }}" class="card" novalidate data-loading-form>
    @csrf @method('PUT')
    <div class="card-body row g-3">
        <div class="col-12">@include('partials.field', ['name' => 'name', 'label' => __('Clinic / hospital name'), 'value' => $organization->name, 'required' => true, 'maxlength' => 150])</div>
        @if (config('clinic.base_domain'))
        <div class="col-12">@include('partials.field', ['name' => 'subdomain', 'label' => __('Web address'), 'value' => $organization->subdomain, 'maxlength' => 40, 'help' => $organization->url() ? 'Their own address: '.$organization->url() : 'Blank = no address of their own. .'.config('clinic.base_domain').' goes after this.'])</div>
        @endif
        <div class="col-md-6">@include('partials.field', ['name' => 'max_branches', 'label' => __('Branches they pay for'), 'type' => 'number', 'value' => $organization->max_branches, 'required' => true, 'help' => $used.' active now. They cannot add or re-activate a branch beyond this.'])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'price_per_branch', 'label' => __('Price per branch per month (₹)'), 'type' => 'number', 'value' => $organization->price_per_branch, 'help' => 'Blank uses your default ('.money(config('clinic.price_per_branch')).').'])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'trial_ends_at', 'label' => __('Trial ends'), 'type' => 'date', 'value' => $organization->trial_ends_at?->toDateString()])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'paid_until', 'label' => __('Paid until'), 'type' => 'date', 'value' => $organization->paid_until?->toDateString(), 'help' => __('Normally set by recording a payment.')])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'grace_days', 'label' => __('Grace days'), 'type' => 'number', 'value' => $organization->grace_days, 'required' => true, 'help' => __('After it lapses: a reminder, then read-only.')])</div>
        <div class="col-12">
            <label for="notes" class="form-label">{{ __('Notes') }}</label>
            <textarea name="notes" id="notes" rows="3" maxlength="2000" class="form-control">{{ old('notes', $organization->notes) }}</textarea>
        </div>
        <div class="col-12"><div class="form-check form-switch">
            <input type="hidden" name="is_active" value="0">
            <input class="form-check-input" type="checkbox" role="switch" name="is_active" id="is_active" value="1" @checked(old('is_active', $organization->is_active))>
            <label class="form-check-label" for="is_active">{{ __('Active') }} <span class="text-muted">{{ __('(switch off to suspend: their staff are signed out and cannot log in)') }}</span></label>
        </div></div>
    </div>
    <div class="card-footer d-flex justify-content-between">
        <a href="{{ route('platform.organizations.index') }}" class="btn btn-light">{{ __('Back') }}</a>
        <button class="btn btn-primary">{{ __('Save changes') }}</button>
    </div>
</form>

<div class="card mt-3"><div class="card-header">{{ __('Admin login') }}</div><div class="card-body">
    @if ($admin)
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><div class="fw-semibold">{{ $admin->name }}</div><div class="text-muted small">{{ $admin->email }}@if ($admin->phone) · {{ $admin->phone }}@endif</div></div>
            <div class="d-flex gap-2">
            @if ($organization->is_active && $admin->is_active)
                <form method="POST" action="{{ route('platform.organizations.impersonate', $organization) }}">@csrf
                    <button class="btn btn-warning btn-sm" onclick="return confirm('Sign in as {{ $admin->email }} to help this clinic? It is recorded.')"><i class="bi bi-person-badge me-1"></i>{{ __('Sign in as this clinic') }}</button></form>
            @endif
            <form method="POST" action="{{ route('platform.organizations.reset-password', $organization) }}">@csrf
                <button class="btn btn-outline-secondary btn-sm" onclick="return confirm('Set a new password for {{ $admin->email }}? The old one stops working.')"><i class="bi bi-key me-1"></i>{{ __('Reset admin password') }}</button></form>
            </div>
        </div>
    @else
        <div class="text-muted">{{ __('This clinic has no admin login yet.') }}</div>
    @endif
</div></div>
</div>

<div class="col-xl-5">
    {{-- record a payment --}}
    <div class="card mb-3"><div class="card-header">{{ __('Record a payment') }}</div>
        <form method="POST" action="{{ route('platform.organizations.payments.store', $organization) }}" class="card-body row g-2" novalidate data-loading-form id="payForm" data-monthly="{{ $organization->monthlyAmount() }}" data-cover="{{ $organization->coveredUntil()?->toDateString() }}">
            @csrf
            <div class="col-4">@include('partials.field', ['name' => 'months', 'label' => __('Months'), 'type' => 'number', 'value' => 1, 'required' => true, 'id' => 'pay_months', 'bag' => 'default'])</div>
            <div class="col-8">@include('partials.field', ['name' => 'amount', 'label' => __('Amount received (₹)'), 'type' => 'number', 'value' => $organization->monthlyAmount(), 'required' => true, 'id' => 'pay_amount'])</div>
            <div class="col-6">@include('partials.field', ['name' => 'paid_on', 'label' => __('Received on'), 'type' => 'date', 'value' => today()->toDateString(), 'required' => true, 'id' => 'pay_date'])</div>
            <div class="col-6">@include('partials.select', ['name' => 'mode', 'label' => __('How'), 'options' => $modes, 'value' => 'upi', 'required' => true, 'id' => 'pay_mode'])</div>
            <div class="col-12">@include('partials.field', ['name' => 'reference', 'label' => __('Reference (UPI / cheque no.)'), 'maxlength' => 100, 'id' => 'pay_ref'])</div>
            <div class="col-12 form-text">{{ __('They will be covered until') }} <strong id="payUntil">—</strong>.</div>
            <div class="col-12"><button class="btn btn-success w-100"><i class="bi bi-cash-coin me-1"></i>{{ __('Record payment') }}</button></div>
        </form>
    </div>

    {{-- usage --}}
    <div class="card mb-3"><div class="card-header">{{ __('How they use it') }}</div><div class="card-body">
        <div class="row text-center g-2">
            <div class="col-4"><div class="fs-4 fw-semibold">{{ number_format($usage['patients']) }}</div><div class="small text-muted">{{ __('patients') }}</div></div>
            <div class="col-4"><div class="fs-4 fw-semibold">{{ number_format($usage['bills_month']) }}</div><div class="small text-muted">{{ __('bills this month') }}</div></div>
            <div class="col-4"><div class="fs-4 fw-semibold">{{ $usage['logins'] }}</div><div class="small text-muted">{{ __('staff logins') }}</div></div>
        </div>
        <div class="small text-muted mt-2">{{ __('Last sign-in: :v1', ['v1' => $usage['last_login'] ? \Illuminate\Support\Carbon::parse($usage['last_login'])->diffForHumans() : 'never']) }}</div>
        <hr class="my-2">
        <div class="small fw-semibold mb-1">{{ __('Branches (:v1 of :v2 in use)', ['v1' => $used, 'v2' => $organization->max_branches]) }}</div>
        @foreach ($branches as $b)<div class="small d-flex justify-content-between"><span>{{ $b->name }} <span class="text-muted">· {{ $b->code }}</span></span><span class="badge {{ $b->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $b->is_active ? __('Active') : __('Off') }}</span></div>@endforeach
    </div></div>

    {{-- payment history --}}
    <div class="card mb-3"><div class="card-header">{{ __('Payments from this clinic') }}</div><div class="card-body p-0">
        @forelse ($payments as $p)
            <div class="list-row px-3">
                <span><strong>{{ money($p->amount) }}</strong> · {{ $p->months }} {{ \Illuminate\Support\Str::plural('month', $p->months) }}<br>
                    <span class="small text-muted">{{ __(':v1 · :v2:v3 · until :v4', ['v1' => format_date($p->paid_on), 'v2' => $p->mode_label, 'v3' => $p->reference ? ' · '.$p->reference : '', 'v4' => format_date($p->new_paid_until)]) }}<br>{{ __('Invoice') }} <a href="{{ route('subscription.invoice', $p) }}" target="_blank">{{ $p->invoice_number }}</a></span></span>
                @if ($p->id === $latestPaymentId)
                    <form method="POST" action="{{ route('platform.organization-payments.destroy', $p) }}" onsubmit="return confirm('Undo this payment? Their cover goes back to what it was.')">@csrf @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger" title="{{ __('Undo (a mistake)') }}"><i class="bi bi-arrow-counterclockwise"></i></button></form>
                @endif
            </div>
        @empty
            <div class="p-3 text-muted small">{{ __('No payments recorded yet.') }}</div>
        @endforelse
    </div></div>

    {{-- what you did --}}
    <div class="card"><div class="card-header d-flex justify-content-between"><span>{{ __('Your activity on this clinic') }}</span><a href="{{ route('platform.activity.index') }}" class="small fw-semibold">{{ __('All') }}</a></div><div class="card-body p-0">
        @forelse ($activity as $a)
            <div class="px-3 py-2 border-bottom small"><span class="text-muted">{{ format_datetime($a->created_at) }} · {{ $a->user?->name ?? 'System' }}</span><br>{{ $a->description }}</div>
        @empty
            <div class="p-3 text-muted small">{{ __('Nothing yet.') }}</div>
        @endforelse
    </div></div>
</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const $f = $('#payForm'); if (!$f.length) return;
    const monthly = parseFloat($f.data('monthly')) || 0, cover = $f.data('cover');
    const pad = n => String(n).padStart(2, '0');
    function refresh() {
        const m = Math.max(parseInt($('#pay_months').val(), 10) || 1, 1);
        const today = new Date(); today.setHours(0, 0, 0, 0);
        let base = cover ? new Date(cover + 'T00:00:00') : null; if (!base || base < today) base = today;
        const d = new Date(base.getFullYear(), base.getMonth() + m, 1);
        d.setDate(Math.min(base.getDate(), new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate()));   // like adding months without overflow
        $('#payUntil').text(pad(d.getDate()) + '-' + pad(d.getMonth() + 1) + '-' + d.getFullYear());
    }
    $('#pay_months').on('input change', function () {
        if (monthly > 0) $('#pay_amount').val((monthly * Math.max(parseInt(this.value, 10) || 1, 1)).toFixed(2));
        refresh();
    });
    refresh();
})();
$('#copyHandover').on('click', function () {
    const t = document.getElementById('handover'); t.select();
    (navigator.clipboard ? navigator.clipboard.writeText(t.value) : Promise.resolve(document.execCommand('copy'))).then(() => toastr.success('Copied. Paste it into WhatsApp or e-mail.'));
});
</script>
@endpush
