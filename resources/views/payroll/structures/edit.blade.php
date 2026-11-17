@extends('layouts.app')
@section('title', 'Salary structure · '.$employee->name)
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('payroll.structures.index') }}">{{ __('Salary structures') }}</a></li>
    <li class="breadcrumb-item active">{{ $employee->employee_code }}</li>
@endsection

@section('content')
@include('payroll.partials.errors')
<div class="row g-3">
    <div class="{{ auth()->user()->can('payroll.manage') ? 'col-lg-8' : 'col-12' }}">
        @can('payroll.manage')
        <form method="POST" action="{{ route('payroll.structures.update', $employee) }}" class="card" novalidate data-loading-form id="structureForm">
            @csrf @method('PUT')
            <div class="card-header">{{ $latest ? __('Set a new salary structure') : __('Set the salary structure') }} <span class="text-muted small ms-2">{{ $employee->name }} ({{ $employee->employee_code }})</span></div>
            <div class="card-body row g-3">
                <div class="col-md-4">@include('partials.field', ['name' => 'effective_from', 'label' => __('Effective from'), 'type' => 'date', 'value' => $latest ? today()->toDateString() : $employee->joining_date->toDateString(), 'required' => true, 'msg' => 'Enter the date this pay starts from.', 'help' => __('Payroll for a month uses the latest structure that starts on or before the end of that month.')])</div>
                <div class="col-md-4">@include('partials.field', ['name' => 'basic_salary', 'label' => __('Monthly basic salary (₹)'), 'type' => 'number', 'value' => $latest?->basic_salary, 'required' => true, 'msg' => 'Enter the monthly basic salary.'])</div>
                <div class="col-md-4">@include('partials.field', ['name' => 'notes', 'label' => __('Note'), 'value' => '', 'maxlength' => 255, 'placeholder' => __('e.g. Annual increment')])</div>

                <div class="col-12">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="mb-0">{{ __('Allowances and deductions') }}</h6>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="addLine"><i class="bi bi-plus-lg me-1"></i>{{ __('Add component') }}</button>
                    </div>
                    <div class="small text-muted mb-2">{!! __('Only what you add here is ever calculated: no tax, PF or ESI is assumed. A percentage is taken on the basic salary earned that month. Tick "prorate" to scale a fixed amount by attendance.') !!}</div>
                    <div class="table-responsive"><table class="table table-sm align-middle payroll-lines" id="linesTable">
                        <thead><tr><th>{{ __('Name') }}</th><th style="width:130px">{{ __('Type') }}</th><th style="width:150px">{{ __('Calculated as') }}</th><th style="width:130px">{{ __('Amount / %') }}</th><th style="width:80px" class="text-center">{{ __('Prorate') }}</th><th style="width:44px"></th></tr></thead>
                        <tbody id="lines">
                            @foreach ($initialLines as $i => $l)
                                <tr class="payroll-line">
                                    <td><input name="lines[{{ $i }}][name]" value="{{ $l['name'] }}" maxlength="100" class="form-control form-control-sm" placeholder="{{ __('e.g. House rent allowance') }}" required></td>
                                    <td><select name="lines[{{ $i }}][kind]" class="form-select form-select-sm">@foreach ($kinds as $k)<option value="{{ $k->value }}" @selected(($l['kind'] ?? '') === $k->value)>{{ $k->label() }}</option>@endforeach</select></td>
                                    <td><select name="lines[{{ $i }}][calc_type]" class="form-select form-select-sm js-calc">@foreach ($calcTypes as $c)<option value="{{ $c->value }}" @selected(($l['calc_type'] ?? '') === $c->value)>{{ $c->label() }}</option>@endforeach</select></td>
                                    <td><input type="number" name="lines[{{ $i }}][value]" value="{{ $l['value'] }}" min="0" step="0.01" class="form-control form-control-sm" required></td>
                                    <td class="text-center"><input type="checkbox" name="lines[{{ $i }}][prorate]" value="1" class="form-check-input js-prorate" @checked(! empty($l['prorate']))></td>
                                    <td><button type="button" class="btn btn-sm btn-outline-danger js-remove-line" title="{{ __('Remove') }}"><i class="bi bi-x-lg"></i></button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                    <div class="small text-muted d-none" id="noLines">{{ __('No allowances or deductions: the employee is paid the basic salary only.') }}</div>
                </div>

                <div class="col-12"><div class="payroll-preview border rounded p-3 bg-body-tertiary">
                    <div class="small text-muted mb-1">{{ __('With full attendance this works out to:') }}</div>
                    <div class="d-flex flex-wrap gap-4"><div>{{ __('Gross') }} <strong id="pvGross">₹0.00</strong></div><div>{{ __('Deductions') }} <strong id="pvDed">₹0.00</strong></div><div>{{ __('Net pay') }} <strong id="pvNet" class="text-primary">₹0.00</strong></div></div>
                </div></div>
            </div>
            <div class="card-footer d-flex justify-content-between"><a href="{{ route('payroll.structures.index') }}" class="btn btn-light">{{ __('Back') }}</a><button class="btn btn-primary px-4">{{ __('Save salary structure') }}</button></div>
        </form>
        @endcan
        @cannot('payroll.manage')
            <div class="alert alert-light border small">{{ __('You can view salary structures but not change them.') }}</div>
        @endcannot
    </div>

    <div class="{{ auth()->user()->can('payroll.manage') ? 'col-lg-4' : 'col-12' }}">
        <div class="card"><div class="card-header">{{ __('History') }}</div>
            <div class="list-group list-group-flush">
                @forelse ($structures as $s)
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between"><strong>{{ __('From :v1', ['v1' => format_date($s->effective_from)]) }}</strong><span>{{ money($s->basic_salary) }}</span></div>
                        @foreach ($s->lines as $l)
                            <div class="small d-flex justify-content-between"><span class="text-muted">{{ $l->kind->label() }}: {{ $l->name }}</span>
                                <span>{{ $l->calc_type === \App\Enums\PayrollCalcType::PercentOfBasic ? rtrim(rtrim((string) $l->value, '0'), '.').'%' : money($l->value) }}</span></div>
                        @endforeach
                        @if ($s->notes)<div class="small text-muted fst-italic">{{ $s->notes }}</div>@endif
                        @if ($s->entries_count)<div class="small text-muted"><i class="bi bi-lock me-1"></i>{{ __('Used by :v1 payslip(s): kept as it is', ['v1' => $s->entries_count]) }}</div>@endif
                    </div>
                @empty
                    <div class="list-group-item">@include('partials.empty', ['icon' => 'bi-sliders', 'text' => __('No salary structure yet.')])</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
