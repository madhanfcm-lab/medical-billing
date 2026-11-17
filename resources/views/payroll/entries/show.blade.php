@extends('layouts.app')
@php
    use App\Enums\PayrollStatus as S;
    use App\Enums\PayrollComponentKind as K;
    $earnings = $entry->lines->where('kind', K::Earning);
    $deductions = $entry->lines->where('kind', K::Deduction);
@endphp
@section('title', $entry->employee->name.' · '.$entry->month_label)
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('payroll.index') }}">Payroll</a></li>
    <li class="breadcrumb-item"><a href="{{ route('payroll.runs.show', $entry->payroll_run_id) }}">{{ $entry->month_label }}</a></li>
    <li class="breadcrumb-item active">{{ $entry->employee->employee_code }}</li>
@endsection
@section('actions')
    @if ($entry->status !== S::Reversed)
        <a href="{{ route('payroll.payslips.show', $entry) }}" target="_blank" class="btn btn-outline-secondary"><i class="bi bi-printer me-1"></i>Payslip</a>
        <a href="{{ route('payroll.payslips.pdf', $entry) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
    @endif
    @if ($entry->status === S::Draft)
        @can('payroll.manage')
            <button class="btn btn-outline-primary js-action" data-url="{{ route('payroll.entries.refresh', $entry) }}" data-method="POST" data-title="Recalculate this payslip?" data-text="It is recalculated from the latest attendance and salary structure. Your adjustments are kept." data-confirm="Yes, recalculate"><i class="bi bi-arrow-repeat me-1"></i>Refresh from attendance</button>
        @endcan
    @endif
    @if ($entry->status === S::Approved)
        @can('payroll.pay')
            @unless ($entry->has_nothing_to_pay)
                <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#payModal"><i class="bi bi-cash-coin me-1"></i>Record payment</button>
            @endunless
        @endcan
    @endif
    @if (in_array($entry->status, [S::Draft, S::Reviewed], true) && auth()->user()->can('payroll.manage'))
        <button class="btn btn-outline-danger payroll-reverse-btn" data-url="{{ route('payroll.entries.reverse', $entry) }}" data-title="Reverse this employee's payroll" data-text="The entry is kept for history and can be generated again."><i class="bi bi-arrow-counterclockwise me-1"></i>Reverse</button>
    @elseif ($entry->status === S::Approved && auth()->user()->can('payroll.approve'))
        <button class="btn btn-outline-danger payroll-reverse-btn" data-url="{{ route('payroll.entries.reverse', $entry) }}" data-title="Reverse this approved salary" data-text="Only possible because it is not paid yet. The entry is kept for history and can be generated again."><i class="bi bi-arrow-counterclockwise me-1"></i>Reverse</button>
    @endif
@endsection

@section('content')
@include('payroll.partials.errors')
<div class="row g-3">
    <div class="col-lg-4">
        <div class="card mb-3"><div class="card-body">
            <dl class="row mb-0 detail-list">
                <dt class="col-5">Employee</dt><dd class="col-7"><strong>{{ $entry->employee->name }}</strong><div class="small text-muted">{{ $entry->employee->employee_code }} · {{ $entry->employee->designation ?? '—' }}</div></dd>
                <dt class="col-5">Salary month</dt><dd class="col-7">{{ $entry->month_label }}</dd>
                <dt class="col-5">Status</dt><dd class="col-7">@include('payroll.partials.status', ['status' => $entry->status])</dd>
                @if ($entry->status === S::Reversed)
                    <dt class="col-5">Reversed</dt><dd class="col-7 text-danger">{{ format_datetime($entry->reversed_at) }}<div class="small">{{ $entry->reversal_reason }}</div></dd>
                @endif
                @if ($entry->salaryPayment)
                    <dt class="col-5">Paid</dt><dd class="col-7">{{ money($entry->salaryPayment->amount) }} on {{ format_date($entry->salaryPayment->payment_date) }}<div class="small text-muted">{{ $entry->salaryPayment->mode->label() }}{{ $entry->salaryPayment->reference_no ? ' · '.$entry->salaryPayment->reference_no : '' }}</div></dd>
                @endif
            </dl>
        </div></div>
        <div class="card"><div class="card-header">Attendance used</div><div class="card-body">
            <div class="row g-2 text-center mb-3">
                <div class="col-3"><div class="fs-5 fw-bold text-success">{{ $entry->present_days }}</div><div class="small text-muted">P</div></div>
                <div class="col-3"><div class="fs-5 fw-bold text-warning">{{ $entry->half_days }}</div><div class="small text-muted">HD</div></div>
                <div class="col-3"><div class="fs-5 fw-bold text-info">{{ $entry->leave_days }}</div><div class="small text-muted">L</div></div>
                <div class="col-3"><div class="fs-5 fw-bold text-danger">{{ $entry->absent_days }}</div><div class="small text-muted">A</div></div>
            </div>
            <dl class="row mb-0 small">
                <dt class="col-7">Days in month</dt><dd class="col-5 text-end">{{ $entry->period_days }}</dd>
                @if ($entry->payable_window_days < $entry->period_days)<dt class="col-7">Days from joining date</dt><dd class="col-5 text-end">{{ $entry->payable_window_days }}</dd>@endif
                <dt class="col-7">Days without a record</dt><dd class="col-5 text-end {{ $entry->unmarked_days ? 'text-warning fw-semibold' : '' }}">{{ $entry->unmarked_days }}</dd>
                <dt class="col-7">Payable days</dt><dd class="col-5 text-end fw-bold">{{ $entry->payable_days }}</dd>
            </dl>
            @if ($entry->unmarked_days > 0)
                <div class="small text-muted mt-2"><i class="bi bi-exclamation-triangle text-warning me-1"></i>Days with no attendance record are {{ config('payroll.unmarked_days_paid') ? 'counted as paid' : 'not paid' }}. Mark attendance, then refresh a draft.</div>
            @endif
        </div></div>
    </div>

    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header">Pay breakdown</div>
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead class="table-light"><tr><th>Component</th><th>Basis</th><th class="text-end">Amount</th><th></th></tr></thead>
                <tbody>
                    <tr><td class="fw-semibold">Basic salary <span class="badge bg-success-subtle text-success">Earning</span></td>
                        <td class="small text-muted">{{ money($entry->basic_salary) }} × {{ $entry->payable_days }}/{{ $entry->period_days }} days</td><td class="text-end">{{ money($entry->earned_basic) }}</td><td></td></tr>
                    @foreach ($earnings as $l) @include('payroll.entries._line') @endforeach
                    <tr class="table-light"><th colspan="2">Gross pay</th><th class="text-end">{{ money($entry->total_earnings) }}</th><th></th></tr>
                    @foreach ($deductions as $l) @include('payroll.entries._line') @endforeach
                    <tr class="table-light"><th colspan="2">Total deductions</th><th class="text-end">{{ money($entry->total_deductions) }}</th><th></th></tr>
                    <tr class="table-primary"><th colspan="2" class="fs-6">Net pay</th><th class="text-end fs-5">{{ money($entry->net_pay) }}</th><th></th></tr>
                </tbody>
            </table></div>
            @if (to_paise($entry->net_pay) < 0)<div class="card-footer text-danger small"><i class="bi bi-exclamation-octagon me-1"></i>Net pay is below zero. Correct the deductions before this payroll can be approved.</div>@endif
        </div>

        @if ($entry->status === S::Draft)
            @can('payroll.manage')
            <div class="card"><div class="card-header">Add a one-off adjustment</div>
                <form method="POST" action="{{ route('payroll.entries.adjustments.store', $entry) }}" class="card-body row g-2 align-items-end" novalidate data-loading-form>
                    @csrf
                    <div class="col-md-4"><label class="form-label" for="adj_name">Description <span class="text-danger">*</span></label><input name="name" id="adj_name" maxlength="100" class="form-control" required placeholder="e.g. Festival bonus, Advance recovery"><div class="invalid-feedback">Say what it is for.</div></div>
                    <div class="col-md-3"><label class="form-label" for="adj_kind">Type</label><select name="kind" id="adj_kind" class="form-select">@foreach (K::cases() as $k)<option value="{{ $k->value }}">{{ $k->label() }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label" for="adj_amount">Amount (₹) <span class="text-danger">*</span></label><input type="number" name="amount" id="adj_amount" min="0.01" step="0.01" class="form-control" required><div class="invalid-feedback">Enter the amount.</div></div>
                    <div class="col-md-2"><button class="btn btn-primary w-100">Add</button></div>
                </form>
            </div>
            @endcan
        @endif
    </div>
</div>

@if ($entry->status === S::Approved)
@can('payroll.pay')
<div class="modal fade" id="payModal" tabindex="-1" aria-labelledby="payTitle" aria-hidden="true"><div class="modal-dialog">
    <form class="modal-content" method="POST" action="{{ route('payroll.entries.pay', $entry) }}" novalidate data-loading-form>
        @csrf
        <div class="modal-header"><h5 class="modal-title" id="payTitle"><i class="bi bi-cash-coin me-2"></i>Record salary payment</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body row g-3">
            <div class="col-12 alert alert-light border mb-0 small">Record this only when the salary has actually been paid. It creates the salary payment record of <strong>{{ money($entry->net_pay) }}</strong> for {{ $entry->employee->name }} ({{ $entry->month_label }}).</div>
            <div class="col-md-6">@include('partials.field', ['name' => 'payment_date', 'label' => 'Paid on', 'type' => 'date', 'value' => today()->toDateString(), 'required' => true, 'msg' => 'Enter the payment date (not in the future).'])</div>
            <div class="col-md-6"><label class="form-label" for="mode">Mode <span class="text-danger">*</span></label>
                <select name="mode" id="mode" class="form-select" required>@foreach ($modes as $m)<option value="{{ $m['value'] }}" data-ref="{{ $m['ref'] ? 1 : 0 }}" @selected(old('mode') === $m['value'])>{{ $m['label'] }}</option>@endforeach</select></div>
            <div class="col-12 d-none" id="refWrap"><label class="form-label" for="reference_no">Reference no. <span class="text-danger">*</span></label><input name="reference_no" id="reference_no" maxlength="100" value="{{ old('reference_no') }}" class="form-control"><div class="invalid-feedback">Required for non-cash payments.</div></div>
            <div class="col-12">@include('partials.field', ['name' => 'notes', 'label' => 'Note', 'maxlength' => 200])</div>
            @if ($errors->has('confirm_existing'))
                <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="confirm_existing" value="1" id="confirm_existing"><label class="form-check-label" for="confirm_existing">{{ $errors->first('confirm_existing') }}</label></div></div>
            @endif
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success px-4">Record payment</button></div>
    </form>
</div></div>
@endcan
@endif
@include('payroll.partials.reverse-modal')
@endsection

@push('scripts')
<script>
$('#payment_date').attr('max', todayYmd());
function syncRef() { const r = $('#mode option:selected').data('ref') == 1; $('#refWrap').toggleClass('d-none', !r); $('#reference_no').prop('required', r); }
$('#mode').on('change', syncRef); syncRef();
@if ($errors->any() && $entry->status === S::Approved)
    new bootstrap.Modal(document.getElementById('payModal')).show();
@endif
</script>
@endpush
