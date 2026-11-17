{{-- Line editor. Params: $items, $cost (bool: unit cost column), $lot (bool: batch / expiry fields), $available (optional item_id => quantity), $rows (old input lines) --}}
@php
    $cost = $cost ?? false; $lot = $lot ?? false; $available = $available ?? null;
    $rows = old('lines', $rows ?? [[]]);
    if (! is_array($rows) || $rows === []) { $rows = [[]]; }
    $row = function ($i, $line) use ($items, $cost, $lot, $available) {
        return view('inventory.partials.line', compact('i', 'line', 'items', 'cost', 'lot', 'available'))->render();
    };
@endphp
<div class="inventory-lines">
    <div class="inventory-lines-body">
        @foreach (array_values($rows) as $i => $line)
            {!! $row($i, $line) !!}
        @endforeach
    </div>
    <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="inventoryAddLine"><i class="bi bi-plus-lg me-1"></i>{{ __('Add another item') }}</button>
    <template id="inventoryLineTemplate">{!! $row('__i__', []) !!}</template>
</div>
