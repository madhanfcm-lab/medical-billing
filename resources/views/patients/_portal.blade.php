@can('patients.manage')
@php $account = $patient->portalAccount; $cred = session('portal_credentials'); @endphp
<div class="card mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="fw-semibold"><i class="bi bi-person-lock me-1"></i>{{ __('Patient portal') }}
                @if ($account)<span class="badge {{ $account->is_active ? 'bg-success' : 'bg-secondary' }} ms-1">{{ $account->is_active ? __('Access on') : __('Access off') }}</span>@endif
            </div>
            <div class="small text-muted">
                @if ($account){{ __('Last signed in: :v1. They can see their visits, treatment, bills and payments.', ['v1' => $account->last_login_at ? format_datetime($account->last_login_at) : 'never']) }}
                @else {{ __('Give :v1 a login to see their own visits, treatment details, bills and payments.', ['v1' => $patient->name]) }}@endif
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if (! $account)
                <form method="POST" action="{{ route('patients.portal.store', $patient) }}">@csrf<button class="btn btn-sm btn-primary"><i class="bi bi-key me-1"></i>{{ __('Give portal access') }}</button></form>
            @else
                <form method="POST" action="{{ route('patients.portal.view-as', $patient) }}">@csrf<button class="btn btn-sm btn-outline-dark"><i class="bi bi-eye me-1"></i>{{ __('View as patient') }}</button></form>
                <form method="POST" action="{{ route('patients.portal.reset', $patient) }}" onsubmit="return confirm('Make a new password? The old one stops working.')">@csrf<button class="btn btn-sm btn-outline-primary"><i class="bi bi-arrow-repeat me-1"></i>{{ __('New password') }}</button></form>
                <form method="POST" action="{{ route('patients.portal.toggle', $patient) }}">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $account->is_active ? __('Switch off') : __('Switch on') }}</button></form>
            @endif
        </div>
    </div>
    @if ($cred)
        @php
            $msg = "Hello {$cred['name']}, you can now see your visits, treatment details and bills online.\nSign in: ".route('portal.login')."\nUHID: {$cred['uhid']}\nPassword: {$cred['password']}\nYou will be asked to choose your own password.";
            $digits = preg_replace('/\D+/', '', (string) $cred['phone']);
        @endphp
        <div class="card-footer bg-success-subtle">
            <div class="fw-semibold mb-1"><i class="bi bi-check-circle-fill text-success me-1"></i>{{ __('Login details (shown only now: note them down or send them)') }}</div>
            <div class="row g-2 mb-2"><div class="col-md-4"><div class="small text-muted">{{ __('Address') }}</div><code>{{ route('portal.login') }}</code></div>
                <div class="col-md-4"><div class="small text-muted">{{ __('UHID (username)') }}</div><code class="fs-6">{{ $cred['uhid'] }}</code></div>
                <div class="col-md-4"><div class="small text-muted">{{ __('Password') }}</div><code class="fs-6" id="portalPw">{{ $cred['password'] }}</code></div></div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-outline-dark" onclick="navigator.clipboard.writeText(@js($msg)); this.textContent='Copied'">{{ __('Copy message') }}</button>
                @if (strlen($digits) >= 10)<a class="btn btn-sm btn-success" target="_blank" rel="noopener" href="https://wa.me/{{ strlen($digits) === 10 ? '91'.$digits : $digits }}?text={{ rawurlencode($msg) }}"><i class="bi bi-whatsapp me-1"></i>{{ __('Send on WhatsApp') }}</a>@endif
            </div>
        </div>
    @endif
</div>
@endcan
