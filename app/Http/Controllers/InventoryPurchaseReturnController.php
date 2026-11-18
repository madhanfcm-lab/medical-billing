<?php

namespace App\Http\Controllers;

use App\Enums\InventoryPurchaseStatus;
use App\Http\Requests\Inventory\PurchaseReturnRequest;
use App\Models\InventoryPurchase;
use App\Models\InventoryPurchaseReturn;
use App\Models\InventoryStock;
use App\Services\InventoryPurchaseReturnService;
use App\Support\InventoryScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

/** Returns of received goods to the supplier. The stock and value rules live in InventoryPurchaseReturnService. */
class InventoryPurchaseReturnController extends Controller
{
    public function __construct(private readonly InventoryPurchaseReturnService $returns) {}

    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            $query = InventoryPurchaseReturn::query()->with(['purchase.supplier', 'branch'])->whereIn('branch_id', InventoryScope::branchIds())->select('inventory_purchase_returns.*')
                ->when($request->filled('from'), fn ($q) => $q->whereDate('return_date', '>=', $request->input('from')))
                ->when($request->filled('to'), fn ($q) => $q->whereDate('return_date', '<=', $request->input('to')));

            return DataTables::eloquent($query)
                ->editColumn('return_number', fn (InventoryPurchaseReturn $r) => '<a href="'.route('inventory.returns.show', $r).'" class="fw-semibold">'.e($r->return_number).'</a>')
                ->editColumn('return_date', fn (InventoryPurchaseReturn $r) => format_date($r->return_date))
                ->addColumn('purchase', fn (InventoryPurchaseReturn $r) => '<a href="'.route('inventory.purchases.show', $r->purchase_id).'">'.e($r->purchase?->purchase_number ?? '—').'</a>')
                ->addColumn('supplier', fn (InventoryPurchaseReturn $r) => e($r->purchase?->supplier?->name ?? '—'))
                ->addColumn('branch', fn (InventoryPurchaseReturn $r) => e($r->branch?->name ?? '—'))
                ->editColumn('credit_value', fn (InventoryPurchaseReturn $r) => money($r->credit_value))
                ->editColumn('price_difference', fn (InventoryPurchaseReturn $r) => money($r->price_difference))
                ->filterColumn('purchase', fn ($q, $kw) => $q->whereHas('purchase', fn ($p) => $p->where('purchase_number', 'like', "%{$kw}%")))
                ->filterColumn('supplier', fn ($q, $kw) => $q->whereHas('purchase.supplier', fn ($s) => $s->withTrashed()->where('name', 'like', "%{$kw}%")))
                ->orderColumn('purchase', fn ($q, $dir) => $q->orderBy('purchase_id', $dir))
                ->orderColumn('supplier', fn ($q, $dir) => $q->orderBy('purchase_id', $dir))
                ->orderColumn('branch', fn ($q, $dir) => $q->orderBy('branch_id', $dir))
                ->rawColumns(['return_number', 'purchase'])
                ->toJson();
        }

        return view('inventory.returns.index', ['multi' => InventoryScope::branches()->count() > 1]);
    }

    public function create(InventoryPurchase $purchase): View|RedirectResponse
    {
        $this->authorize('create', [InventoryPurchaseReturn::class, $purchase]);
        if ($purchase->status !== InventoryPurchaseStatus::Received) {
            return redirect()->route('inventory.purchases.show', $purchase)->withErrors(['stock' => 'Only a received purchase can have goods returned.']);
        }
        $purchase->load(['supplier', 'items.item', 'branch']);

        return view('inventory.returns.create', [
            'purchase' => $purchase,
            'returnable' => $this->returns->returnable($purchase),
            'onHand' => InventoryStock::query()->where('branch_id', $purchase->branch_id)->whereIn('item_id', $purchase->items->pluck('item_id'))->pluck('quantity', 'item_id')->all(),
        ]);
    }

    public function store(PurchaseReturnRequest $request, InventoryPurchase $purchase): RedirectResponse
    {
        $this->authorize('create', [InventoryPurchaseReturn::class, $purchase]);
        $return = $this->returns->create($purchase, $request->validated());

        return redirect()->route('inventory.returns.show', $return)->with('success', "{$return->return_number} recorded: the goods have left stock.");
    }

    public function show(InventoryPurchaseReturn $purchaseReturn): View
    {
        $this->authorize('view', $purchaseReturn);

        return view('inventory.returns.show', ['return' => $purchaseReturn->load(['purchase.supplier', 'branch', 'items.item', 'creator'])]);
    }
}
