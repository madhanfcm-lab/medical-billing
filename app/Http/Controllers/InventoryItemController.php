<?php

namespace App\Http\Controllers;

use App\Http\Requests\Inventory\ItemRequest;
use App\Models\InventoryBatch;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryStock;
use App\Support\InventoryQty;
use App\Support\InventoryScope;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class InventoryItemController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            $ids = InventoryScope::branchIds();
            $onHand = fn (): QueryBuilder => DB::table('inventory_stocks')->selectRaw('COALESCE(SUM(quantity), 0)')
                ->whereColumn('inventory_stocks.item_id', 'inventory_items.id')->whereIn('branch_id', $ids);

            $query = InventoryItem::query()->with('category')->select('inventory_items.*')->selectSub($onHand(), 'on_hand')
                ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
                ->when($request->input('status') === 'active', fn ($q) => $q->where('is_active', true))
                ->when($request->input('status') === 'inactive', fn ($q) => $q->where('is_active', false))
                ->when($request->input('status') === 'low', fn ($q) => $q->where('is_active', true)->where('min_stock', '>', 0)
                    ->whereRaw('('.$onHand()->toSql().') <= inventory_items.min_stock', $onHand()->getBindings()));

            return DataTables::eloquent($query)
                ->editColumn('sku', fn (InventoryItem $i) => '<a href="'.route('inventory.items.show', $i).'" class="fw-semibold">'.e($i->sku).'</a>')
                ->editColumn('name', fn (InventoryItem $i) => e($i->name).($i->track_batches || $i->track_expiry ? ' <span class="badge bg-light text-dark border" title="Tracked by '.($i->track_batches ? 'batch' : '').($i->track_batches && $i->track_expiry ? ' and ' : '').($i->track_expiry ? 'expiry' : '').'"><i class="bi bi-upc-scan"></i></span>' : ''))
                ->addColumn('category', fn (InventoryItem $i) => e($i->category?->name ?? '—'))
                ->addColumn('stock', function (InventoryItem $i) {
                    $low = $i->is_active && (float) $i->min_stock > 0 && (float) $i->on_hand <= (float) $i->min_stock;

                    return '<span class="'.($low ? 'text-danger fw-semibold' : '').'">'.e(InventoryQty::show($i->on_hand)).' '.e($i->unit).'</span>'.($low ? ' <span class="badge bg-danger-subtle text-danger">Low</span>' : '');
                })
                ->editColumn('min_stock', fn (InventoryItem $i) => (float) $i->min_stock > 0 ? e(InventoryQty::show($i->min_stock)) : '—')
                ->editColumn('is_active', fn (InventoryItem $i) => view('partials.active-badge', ['active' => $i->is_active])->render())
                ->addColumn('actions', fn (InventoryItem $i) => request()->user()->can('inventory.manage')
                    ? view('partials.master-actions', ['edit' => route('inventory.items.edit', $i), 'delete' => route('inventory.items.destroy', $i), 'label' => $i->name])->render()
                    : '<a href="'.route('inventory.items.show', $i).'" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye"></i></a>')
                ->filterColumn('category', fn ($q, $kw) => $q->whereHas('category', fn ($c) => $c->where('name', 'like', "%{$kw}%")))
                ->orderColumn('category', fn ($q, $dir) => $q->orderBy('category_id', $dir))
                ->orderColumn('stock', fn ($q, $dir) => $q->orderBy('on_hand', $dir))
                ->rawColumns(['sku', 'name', 'stock', 'is_active', 'actions'])
                ->toJson();
        }

        return view('inventory.items.index', ['categories' => InventoryCategory::query()->orderBy('name')->get(['id', 'name']), 'multi' => InventoryScope::branches()->count() > 1]);
    }

    public function create(): View
    {
        return view('inventory.items.form', $this->formData(new InventoryItem(['is_active' => true, 'unit' => 'pcs', 'min_stock' => 0, 'cost_price' => 0])));
    }

    public function store(ItemRequest $request): RedirectResponse
    {
        $item = InventoryItem::create($request->validated());

        return redirect()->route('inventory.items.show', $item)->with('success', "{$item->name} added. Record a purchase or add opening stock to put it on the shelf.");
    }

    public function show(InventoryItem $item): View
    {
        $branches = InventoryScope::branches();
        $ids = $branches->pluck('id');

        return view('inventory.items.show', [
            'item' => $item->load('category'),
            'branches' => $branches,
            'stocks' => InventoryStock::query()->where('item_id', $item->id)->whereIn('branch_id', $ids)->get()->keyBy('branch_id'),
            'batches' => InventoryBatch::query()->with('branch')->where('item_id', $item->id)->whereIn('branch_id', $ids)->where('quantity', '>', 0)
                ->orderByRaw('expiry_date IS NULL')->orderBy('expiry_date')->get(),
            'movements' => InventoryMovement::query()->with(['user', 'branch', 'batch'])->where('item_id', $item->id)->whereIn('branch_id', $ids)->latest('id')->limit(25)->get(),
        ]);
    }

    public function edit(InventoryItem $item): View
    {
        return view('inventory.items.form', $this->formData($item));
    }

    public function update(ItemRequest $request, InventoryItem $item): RedirectResponse
    {
        $item->update($request->validated());

        return redirect()->route('inventory.items.show', $item)->with('success', __('Item updated.'));
    }

    public function destroy(InventoryItem $item): RedirectResponse
    {
        if ($item->hasMovements()) {
            return back()->with('error', "{$item->name} has stock history, so it cannot be deleted. Mark it inactive instead.");
        }
        $item->delete();

        return redirect()->route('inventory.items.index')->with('success', __('Item deleted.'));
    }

    /** @return array<string, mixed> */
    private function formData(InventoryItem $item): array
    {
        return [
            'item' => $item,
            'categories' => InventoryCategory::query()->where(fn ($q) => $q->active()->orWhere('id', $item->category_id))->orderBy('name')->get(['id', 'name']),
            'locked' => $item->exists && $item->hasMovements(),
        ];
    }
}
