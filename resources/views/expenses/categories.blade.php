@extends('layouts.app')
@section('title', __('Expense categories'))
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('expenses.index') }}">{{ __('Expenses') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Categories') }}</li>
@endsection

@section('content')
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card"><div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light"><tr><th>{{ __('Category') }}</th><th class="text-end">{{ __('Expenses') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
                <tbody>
                @forelse ($categories as $c)
                    <tr>
                        <td>{{ $c->name }}@if ($c->description)<div class="small text-muted">{{ $c->description }}</div>@endif</td>
                        <td class="text-end">{{ $c->expenses_count }}</td>
                        <td>@if ($c->is_active)<span class="badge bg-success">{{ __('Active') }}</span>@else<span class="badge bg-secondary">{{ __('Inactive') }}</span>@endif</td>
                        <td class="text-end">
                            <a href="{{ route('expenses.categories.edit', $c) }}" class="btn btn-sm btn-outline-primary" title="{{ __('Edit') }}"><i class="bi bi-pencil"></i></a>
                            <button class="btn btn-sm btn-outline-secondary js-action" data-url="{{ route('expenses.categories.toggle', $c) }}" data-method="POST"
                                    data-title="{{ $c->is_active ? __('Deactivate') : __('Activate') }} {{ e($c->name) }}?" data-text="{{ $c->is_active ? __('It can no longer be chosen for new expenses. Existing expenses keep it.') : __('It can be chosen again.') }}">
                                <i class="bi {{ $c->is_active ? 'bi-toggle-on' : 'bi-toggle-off' }}"></i></button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-4">{{ __('No categories yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div></div>
    </div>
    <div class="col-lg-5">
        <form method="POST" action="{{ $edit ? route('expenses.categories.update', $edit) : route('expenses.categories.store') }}" class="card" novalidate data-loading-form>
            @csrf @if ($edit) @method('PUT') @endif
            <div class="card-header">{{ $edit ? __('Edit category') : __('New category') }}</div>
            <div class="card-body row g-3">
                <div class="col-12">@include('partials.field', ['name' => 'name', 'label' => __('Name'), 'value' => $edit?->name, 'required' => true, 'maxlength' => 100, 'msg' => 'Enter a category name.'])</div>
                <div class="col-12">@include('partials.field', ['name' => 'description', 'label' => __('Description'), 'value' => $edit?->description, 'maxlength' => 255, 'msg' => ''])</div>
            </div>
            <div class="card-footer d-flex justify-content-between">
                @if ($edit)<a href="{{ route('expenses.categories.index') }}" class="btn btn-light">{{ __('Cancel') }}</a>@else<span></span>@endif
                <button class="btn btn-primary">{{ $edit ? __('Save changes') : __('Add category') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection
