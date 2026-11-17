@extends('layouts.app')
@section('title', 'Recurring expenses')
@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('expenses.index') }}">Expenses</a></li>
    <li class="breadcrumb-item active">Recurring</li>
@endsection
@section('actions')<a href="{{ route('expenses.recurring.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>New schedule</a>@endsection

@section('content')
<div class="alert alert-light border small"><i class="bi bi-info-circle me-1"></i>Each night the system creates the expenses that have fallen due. They are created as <strong>submitted</strong>, so someone with approval rights still has to approve them before they count in reports. Running it twice never creates duplicates.</div>
<div class="card"><div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead class="table-light"><tr><th>Schedule</th><th>Category</th><th>Branch</th><th class="text-end">Amount</th><th>Repeats</th><th>Next due</th><th class="text-end">Created</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
        @forelse ($schedules as $s)
            <tr>
                <td>{{ $s->title }}@if ($s->payee)<div class="small text-muted">{{ $s->payee }}</div>@endif</td>
                <td>{{ $s->category?->name }}</td><td>{{ $s->branch?->name }}</td>
                <td class="text-end">{{ money($s->amount) }}</td>
                <td>{{ $s->frequency->label() }}<div class="small text-muted">from {{ format_date($s->start_date) }}@if ($s->end_date) to {{ format_date($s->end_date) }}@endif</div></td>
                <td>{{ $s->next_due_date ? format_date($s->next_due_date) : 'Finished' }}</td>
                <td class="text-end">{{ $s->expenses_count }}</td>
                <td>@if (! $s->is_active)<span class="badge bg-secondary">Paused</span>@elseif ($s->next_due_date)<span class="badge bg-success">Active</span>@else<span class="badge bg-light text-dark border">Finished</span>@endif</td>
                <td class="text-end text-nowrap">
                    @if ($s->is_active && $s->next_due_date && $s->next_due_date->lte(today()))
                        <button class="btn btn-sm btn-outline-success js-action" data-url="{{ route('expenses.recurring.generate', $s) }}" data-method="POST" data-title="Create due expenses now?" data-text="Expenses that are due are created for approval. Existing ones are never duplicated." data-confirm="Yes, create"><i class="bi bi-play-fill"></i></button>
                    @endif
                    <a href="{{ route('expenses.recurring.edit', $s) }}" class="btn btn-sm btn-outline-primary" title="Edit"><i class="bi bi-pencil"></i></a>
                    <button class="btn btn-sm btn-outline-secondary js-action" data-url="{{ route('expenses.recurring.toggle', $s) }}" data-method="POST" data-title="{{ $s->is_active ? 'Pause' : 'Resume' }} this schedule?" data-text="{{ $s->is_active ? 'No new expenses are created while paused.' : 'Due expenses will be created again.' }}"><i class="bi {{ $s->is_active ? 'bi-pause-fill' : 'bi-play-circle' }}"></i></button>
                </td>
            </tr>
        @empty
            <tr><td colspan="9" class="text-center text-muted py-4">No recurring expenses yet. Add rent, internet or any bill that repeats.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>
@endsection
