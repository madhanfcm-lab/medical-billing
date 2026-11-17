@extends('layouts.app')
@section('title', 'Expense · '.money($expense->amount))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('expenses.index') }}">{{ __('Expenses') }}</a></li>
    <li class="breadcrumb-item active">{{ money($expense->amount) }} · {{ $expense->category?->name }}</li>
@endsection
@section('actions')
    @can('update', $expense)<a href="{{ route('expenses.edit', $expense) }}" class="btn btn-outline-primary"><i class="bi bi-pencil me-1"></i>{{ __('Edit') }}</a>@endcan
    @can('submit', $expense)
        <button class="btn btn-primary js-action" data-url="{{ route('expenses.submit', $expense) }}" data-method="POST" data-title="{{ __('Submit for approval?') }}" data-text="It stays out of the reports until approved." data-confirm="Yes, submit"><i class="bi bi-send me-1"></i>{{ __('Submit') }}</button>
    @endcan
    @can('approve', $expense)
        <button class="btn btn-success js-action" data-url="{{ route('expenses.approve', $expense) }}" data-method="POST" data-title="Approve {{ money($expense->amount) }}?" data-text="It will count as an expense in reports and the profit and loss." data-confirm="Yes, approve"><i class="bi bi-check-circle me-1"></i>{{ __('Approve') }}</button>
        <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#noteModal" data-note-url="{{ route('expenses.reject', $expense) }}" data-note-title="Reject this expense"><i class="bi bi-x-circle me-1"></i>{{ __('Reject') }}</button>
    @endcan
    @can('reverse', $expense)
        <button class="btn btn-outline-warning" data-bs-toggle="modal" data-bs-target="#noteModal" data-note-url="{{ route('expenses.reverse', $expense) }}" data-note-title="Reverse the approval"><i class="bi bi-arrow-counterclockwise me-1"></i>{{ __('Reverse approval') }}</button>
    @endcan
    @can('delete', $expense)
        <button class="btn btn-outline-danger js-action" data-url="{{ route('expenses.destroy', $expense) }}" data-method="DELETE" data-title="{{ __('Delete this expense?') }}" data-text="Only drafts and rejected entries can be deleted. The audit log keeps its history." data-confirm="Yes, delete"><i class="bi bi-trash me-1"></i>{{ __('Delete') }}</button>
    @endcan
@endsection

@section('content')
@if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@if ($expense->status === \App\Enums\ExpenseStatus::Rejected)
    <div class="alert alert-danger"><strong>{{ __('Rejected') }}</strong> {{ __('by :v1 on :v2: “:v3”', ['v1' => $expense->reviewer?->name ?? '—', 'v2' => format_datetime($expense->reviewed_at), 'v3' => $expense->review_note]) }}</div>
@elseif ($expense->status === \App\Enums\ExpenseStatus::Draft && $expense->review_note)
    <div class="alert alert-warning"><strong>{{ __('Approval reversed') }}</strong> {{ __('by :v1 on :v2: “:v3”', ['v1' => $expense->reviewer?->name ?? '—', 'v2' => format_datetime($expense->reviewed_at), 'v3' => $expense->review_note]) }}</div>
@endif
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center"><span>{{ __('Details') }}</span><span class="badge {{ $expense->status->badge() }}">{{ $expense->status->label() }}</span></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">{{ __('Amount') }}</dt><dd class="col-sm-8 fs-5 fw-semibold">{{ money($expense->amount) }}</dd>
                    <dt class="col-sm-4">{{ __('Date') }}</dt><dd class="col-sm-8">{{ format_date($expense->expense_date) }}</dd>
                    <dt class="col-sm-4">{{ __('Category') }}</dt><dd class="col-sm-8">{{ $expense->category?->name }}</dd>
                    <dt class="col-sm-4">{{ __('Branch') }}</dt><dd class="col-sm-8">{{ $expense->branch?->name }}</dd>
                    <dt class="col-sm-4">{{ __('Paid by') }}</dt><dd class="col-sm-8">{{ $expense->payment_method->label() }}</dd>
                    <dt class="col-sm-4">{{ __('Supplier / payee') }}</dt><dd class="col-sm-8">{{ $expense->payee ?? '—' }}</dd>
                    <dt class="col-sm-4">{{ __('Reference') }}</dt><dd class="col-sm-8">{{ $expense->reference_no ?? '—' }}</dd>
                    <dt class="col-sm-4">{{ __('Description') }}</dt><dd class="col-sm-8">{{ $expense->description ?? '—' }}</dd>
                    <dt class="col-sm-4">{{ __('Receipt') }}</dt>
                    <dd class="col-sm-8">
                        @if ($expense->hasReceipt())
                            <a href="{{ route('expenses.receipt', $expense) }}" target="_blank" rel="noopener"><i class="bi bi-paperclip me-1"></i>{{ $expense->receipt_name }}</a>
                            <a href="{{ route('expenses.receipt', [$expense, 'download' => 1]) }}" class="ms-2 small">{{ __('Download') }}</a>
                            <span class="text-muted small">({{ number_format($expense->receipt_size / 1024, 0) }} KB)</span>
                        @else — @endif
                    </dd>
                    @if ($expense->recurring)<dt class="col-sm-4">{{ __('Recurring') }}</dt><dd class="col-sm-8"><i class="bi bi-arrow-repeat me-1"></i>{{ $expense->recurring->title }} ({{ $expense->recurring->frequency->label() }})</dd>@endif
                    <dt class="col-sm-4">{{ __('Entered by') }}</dt><dd class="col-sm-8">{{ $expense->creator?->name ?? '—' }} on {{ format_datetime($expense->created_at) }}</dd>
                    @if ($expense->submitted_at)<dt class="col-sm-4">{{ __('Submitted') }}</dt><dd class="col-sm-8">{{ $expense->submitter?->name ?? '—' }} on {{ format_datetime($expense->submitted_at) }}</dd>@endif
                    @if ($expense->status === \App\Enums\ExpenseStatus::Approved)<dt class="col-sm-4">{{ __('Approved') }}</dt><dd class="col-sm-8">{{ $expense->reviewer?->name ?? '—' }} on {{ format_datetime($expense->reviewed_at) }}</dd>@endif
                </dl>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header">{{ __('History') }}</div>
            <ul class="list-group list-group-flush">
                @forelse ($history as $h)
                    <li class="list-group-item small">
                        <span class="badge {{ $h->event_badge }}">{{ ucfirst($h->event) }}</span>
                        <span class="text-muted">{{ $h->user?->name ?? 'System' }} · {{ format_datetime($h->created_at) }}</span>
                        @if ($h->event === 'updated' && $h->new_values)
                            <div class="mt-1">@foreach ($h->new_values as $field => $new)<div>{{ \Illuminate\Support\Str::headline($field) }}: <span class="text-muted">{{ \App\Models\ActivityLog::formatValue($field, $h->old_values[$field] ?? null) }}</span> → {{ \App\Models\ActivityLog::formatValue($field, $new) }}</div>@endforeach</div>
                        @endif
                    </li>
                @empty
                    <li class="list-group-item text-muted small">{{ __('No history yet.') }}</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>

<div class="modal fade" id="noteModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="POST" class="modal-content" id="noteForm" data-loading-form novalidate>
    @csrf
    <div class="modal-header"><h5 class="modal-title" id="noteTitle">{{ __('Reason') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
    <div class="modal-body">
        <label for="note" class="form-label">{{ __('Reason') }} <span class="text-danger">*</span></label>
        <input name="note" id="note" class="form-control" required minlength="3" maxlength="255">
        <div class="invalid-feedback">{{ __('Please give a reason (at least 3 characters).') }}</div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button class="btn btn-danger">{{ __('Confirm') }}</button></div>
</form></div></div>
@endsection

@push('scripts')
<script>
document.getElementById('noteModal').addEventListener('show.bs.modal', e => {
    document.getElementById('noteForm').action = e.relatedTarget.dataset.noteUrl;
    document.getElementById('noteTitle').textContent = e.relatedTarget.dataset.noteTitle;
});
</script>
@endpush
