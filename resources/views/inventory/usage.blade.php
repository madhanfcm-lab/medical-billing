@extends('layouts.app')
@section('title', 'Record usage')
@section('breadcrumbs')<li class="breadcrumb-item">Inventory</li><li class="breadcrumb-item active">Record usage</li>@endsection

@section('content')
@include('inventory.partials.errors')
<form method="POST" action="{{ route('inventory.usage.store') }}" novalidate data-loading-form>
    @csrf
    <div class="card mb-3"><div class="card-body row g-3">
        <div class="col-md-3">@include('partials.field', ['name' => 'date', 'label' => 'Date used', 'type' => 'date', 'value' => today()->toDateString(), 'required' => true])</div>
        <div class="col-md-6">@include('partials.field', ['name' => 'notes', 'label' => 'Used for (optional)', 'maxlength' => 255, 'placeholder' => 'e.g. Root canal, chair 2'])</div>
        <div class="col-md-3"><label class="form-label">Taken from</label><div class="form-control-plaintext fw-semibold">{{ $branch?->name }}</div></div>
    </div></div>
    <div class="card mb-3">
        <div class="card-header">Items used</div>
        <div class="card-body">
            @php $available = \App\Models\InventoryStock::query()->where('branch_id', app(\App\Support\CurrentBranch::class)->writeId())->pluck('quantity', 'item_id')->all(); @endphp
            @include('inventory.partials.lines', ['items' => $items, 'available' => $available])
            <div class="form-text mt-2">Stock is taken from the batch that expires first. Expired batches are never used.</div>
        </div>
    </div>
    <div class="d-flex justify-content-end"><button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Record usage</button></div>
</form>
@endsection
