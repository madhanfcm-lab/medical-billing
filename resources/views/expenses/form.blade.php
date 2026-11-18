@extends('layouts.app')
@php $editing = $expense->exists; $suppliesSlug = \App\Services\ExpenseCategoryService::clinicalSuppliesSlug(); @endphp
@section('title', $editing ? 'Edit expense' : 'New expense')
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('expenses.index') }}">{{ __('Expenses') }}</a></li>
    <li class="breadcrumb-item active">{{ $editing ? __('Edit') : __('New') }}</li>
@endsection

@section('content')
@if ($editing && $expense->status === \App\Enums\ExpenseStatus::Rejected)
    <div class="alert alert-danger" style="max-width:760px"><strong>{{ __('Rejected') }}</strong> {{ __('by :v1: “:v2”. Correct it and submit again.', ['v1' => $expense->reviewer?->name ?? '—', 'v2' => $expense->review_note]) }}</div>
@endif
<form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('expenses.update', $expense) : route('expenses.store') }}" class="card" style="max-width:760px" novalidate data-loading-form>
    @csrf @if ($editing) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-12 alert alert-light border mb-0 small"><i class="bi bi-info-circle me-1"></i>{{ __('Record money that has been spent. It counts in reports only once it is') }} <strong>{{ __('approved') }}</strong>.</div>
        <div class="col-md-6">
            <label class="form-label" for="expense_category_id">{{ __('Category') }} <span class="text-danger">*</span></label>
            <select name="expense_category_id" id="expense_category_id" class="form-select @error('expense_category_id') is-invalid @enderror" required>
                <option value="">{{ __('Select category…') }}</option>
                @foreach ($categories as $c)<option value="{{ $c->id }}" @if ($c->slug === $suppliesSlug) data-supplies="1" @endif @selected((string) old('expense_category_id', $expense->expense_category_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach
            </select>
            <div class="invalid-feedback">{{ $errors->first('expense_category_id') ?: 'Select a category.' }}</div>
            <div class="alert alert-warning small mt-2 mb-0 d-none" id="suppliesWarning" role="alert"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('Use this category only for supplies you do not track in Inventory. Stock you enter under Inventory > Purchases is counted automatically as "Inventory cost" when it is used, so recording the same purchase here would count it twice.') }}</div>
        </div>
        <div class="col-md-3">@include('partials.field', ['name' => 'expense_date', 'label' => __('Date'), 'type' => 'date', 'value' => $expense->expense_date?->format('Y-m-d'), 'required' => true, 'msg' => 'Enter the expense date (not in the future).'])</div>
        <div class="col-md-3">@include('partials.field', ['name' => 'amount', 'label' => __('Amount (₹)'), 'type' => 'number', 'value' => $expense->amount, 'required' => true, 'msg' => 'Enter the amount.'])</div>
        <div class="col-md-4">
            <label class="form-label" for="payment_method">{{ __('Paid by') }} <span class="text-danger">*</span></label>
            <select name="payment_method" id="payment_method" class="form-select @error('payment_method') is-invalid @enderror" required>
                @foreach ($methods as $v => $l)<option value="{{ $v }}" @selected(old('payment_method', $expense->payment_method?->value) === $v)>{{ $l }}</option>@endforeach
            </select>
            <div class="invalid-feedback">{{ $errors->first('payment_method') }}</div>
        </div>
        <div class="col-md-4">@include('partials.field', ['name' => 'payee', 'label' => __('Supplier / payee'), 'value' => $expense->payee, 'maxlength' => 150, 'msg' => ''])</div>
        <div class="col-md-4">@include('partials.field', ['name' => 'reference_no', 'label' => __('Reference / bill no.'), 'value' => $expense->reference_no, 'maxlength' => 100, 'msg' => ''])</div>
        <div class="col-12">@include('partials.field', ['name' => 'description', 'label' => __('Description'), 'value' => $expense->description, 'maxlength' => 500, 'msg' => ''])</div>
        <div class="col-12">
            <label class="form-label" for="receipt">{{ __('Receipt (PDF, JPG, PNG or WebP, up to 5 MB)') }}</label>
            <input type="file" name="receipt" id="receipt" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" class="form-control @error('receipt') is-invalid @enderror">
            <div class="invalid-feedback">{{ $errors->first('receipt') }}</div>
            @if ($editing && $expense->hasReceipt())
                <div class="form-text">{{ __('Current:') }} <a href="{{ route('expenses.receipt', $expense) }}" target="_blank" rel="noopener">{{ $expense->receipt_name }}</a>{{ __('. Choosing a file replaces it.') }}</div>
                <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="remove_receipt" value="1" id="remove_receipt"><label class="form-check-label small" for="remove_receipt">{{ __('Remove the current receipt') }}</label></div>
            @endif
        </div>
        @error('action')<div class="col-12"><div class="text-danger small">{{ $message }}</div></div>@enderror
    </div>
    <div class="card-footer d-flex justify-content-between flex-wrap gap-2">
        <a href="{{ $editing ? route('expenses.show', $expense) : route('expenses.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>
        <div class="d-flex gap-2 flex-wrap">
            <button name="action" value="draft" class="btn btn-outline-secondary">{{ __('Save :v1', ['v1' => $editing && $expense->status->value === 'rejected' ? 'changes' : 'as draft']) }}</button>
            <button name="action" value="submit" class="btn btn-primary">{{ __('Save & submit for approval') }}</button>
            @if ($canApproveOwn)<button name="action" value="approve" class="btn btn-success">{{ __('Save & approve') }}</button>@endif
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
$('#amount').attr({ min: 0.01, step: '0.01' });
const suppliesWarn = () => $('#suppliesWarning').toggleClass('d-none', !$('#expense_category_id option:selected').data('supplies'));
$('#expense_category_id').on('change', suppliesWarn); suppliesWarn();
$('#expense_date').attr('max', todayYmd());
</script>
@endpush
