<?php

namespace App\Http\Controllers;

use App\Enums\InventoryPurchaseStatus;
use App\Http\Requests\Inventory\CancelPurchaseRequest;
use App\Http\Requests\Inventory\PurchaseRequest;
use App\Models\InventoryItem;
use App\Models\InventoryPurchase;
use App\Models\InventorySupplier;
use App\Services\InventoryPurchaseService;
use App\Support\CurrentBranch;
use App\Support\InventoryScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class InventoryPurchaseController extends Controller
{
    public function __construct(private readonly InventoryPurchaseService $purchases) {}

    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            $query = InventoryPurchase::query()->with(['supplier', 'branch'])->whereIn('branch_id', InventoryScope::branchIds())->select('inventory_purchases.*')
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
                ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->integer('supplier_id')))
                ->when($request->filled('from'), fn ($q) => $q->whereDate('purchase_date', '>=', $request->input('from')))
                ->when($request->filled('to'), fn ($q) => $q->whereDate('purchase_date', '<=', $request->input('to')));

            return DataTables::eloquent($query)
                ->editColumn('purchase_number', fn (InventoryPurchase $p) => '<a href="'.route('inventory.purchases.show', $p).'" class="fw-semibold">'.e($p->purchase_number).'</a>')
                ->editColumn('purchase_date', fn (InventoryPurchase $p) => format_date($p->purchase_date))
                ->addColumn('supplier', fn (InventoryPurchase $p) => e($p->supplier?->name ?? '—'))
                ->addColumn('branch', fn (InventoryPurchase $p) => e($p->branch?->name ?? '—'))
                ->editColumn('supplier_invoice_no', fn (InventoryPurchase $p) => e($p->supplier_invoice_no ?? '—'))
                ->editColumn('total_amount', fn (InventoryPurchase $p) => money($p->total_amount))
                ->editColumn('status', fn (InventoryPurchase $p) => '<span class="badge '.$p->status->badge().'">'.e($p->status->label()).'</span>')
                ->filterColumn('supplier', fn ($q, $kw) => $q->whereHas('supplier', fn ($s) => $s->withTrashed()->where('name', 'like', "%{$kw}%")))
                ->orderColumn('supplier', fn ($q, $dir) => $q->orderBy('supplier_id', $dir))
                ->orderColumn('branch', fn ($q, $dir) => $q->orderBy('branch_id', $dir))
                ->rawColumns(['purchase_number', 'status'])
                ->toJson();
        }

        return view('inventory.purchases.index', [
            'suppliers' => InventorySupplier::withTrashed()->orderBy('name')->get(['id', 'name']),
            'multi' => InventoryScope::branches()->count() > 1,
        ]);
    }

    public function create(): View
    {
        return view('inventory.purchases.create', [
            'suppliers' => InventorySupplier::query()->active()->orderBy('name')->get(['id', 'name']),
            'items' => InventoryItem::query()->active()->orderBy('name')->get(),
            'branch' => app(CurrentBranch::class)->model(),
        ]);
    }

    public function store(PurchaseRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $purchase = $this->purchases->create($data, (bool) $data['receive_now']);

        return redirect()->route('inventory.purchases.show', $purchase)
            ->with('success', $purchase->status === InventoryPurchaseStatus::Received ? "{$purchase->purchase_number} saved and the stock received." : "{$purchase->purchase_number} saved. Mark it received when the goods arrive.");
    }

    public function show(InventoryPurchase $purchase): View
    {
        return view('inventory.purchases.show', ['purchase' => $purchase->load(['supplier', 'items.item', 'branch', 'receiver', 'creator', 'returns'])]);
    }

    public function receive(InventoryPurchase $purchase): RedirectResponse
    {
        $this->purchases->receive($purchase);

        return redirect()->route('inventory.purchases.show', $purchase)->with('success', "{$purchase->purchase_number} received: the stock is now on the shelf.");
    }

    public function cancel(CancelPurchaseRequest $request, InventoryPurchase $purchase): RedirectResponse
    {
        $this->purchases->cancel($purchase, $request->validated('reason'));

        return redirect()->route('inventory.purchases.show', $purchase)->with('success', "{$purchase->purchase_number} cancelled.");
    }
}
