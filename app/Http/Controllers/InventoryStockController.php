<?php

namespace App\Http\Controllers;

use App\Enums\InventoryMovementType;
use App\Http\Requests\Inventory\AdjustmentRequest;
use App\Http\Requests\Inventory\ReverseUsageRequest;
use App\Http\Requests\Inventory\UsageRequest;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Services\InventoryStockService;
use App\Support\CurrentBranch;
use App\Support\InventoryQty;
use App\Support\InventoryScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

/** Usage, manual adjustments and the movement ledger. */
class InventoryStockController extends Controller
{
    public function __construct(private readonly InventoryStockService $stock) {}

    public function movements(Request $request): View|JsonResponse
    {
        $canReverse = (bool) $request->user()?->can('inventory.adjust');
        if ($request->ajax()) {
            $query = InventoryMovement::query()->with(['item', 'user', 'branch', 'batch', 'reversal'])->whereIn('branch_id', InventoryScope::branchIds())->select('inventory_movements.*')
                ->when($request->filled('item_id'), fn ($q) => $q->where('item_id', $request->integer('item_id')))
                ->when(InventoryMovementType::tryFrom((string) $request->input('type')), fn ($q, $t) => $q->where('type', $t->value))
                ->when($request->filled('from'), fn ($q) => $q->whereDate('occurred_on', '>=', $request->input('from')))
                ->when($request->filled('to'), fn ($q) => $q->whereDate('occurred_on', '<=', $request->input('to')));

            return DataTables::eloquent($query)
                ->editColumn('occurred_on', fn (InventoryMovement $m) => format_date($m->occurred_on))
                ->addColumn('item', fn (InventoryMovement $m) => '<a href="'.route('inventory.items.show', $m->item_id).'">'.e($m->item->name).'</a><div class="small text-muted">'.e($m->item->sku).'</div>')
                ->addColumn('branch', fn (InventoryMovement $m) => e($m->branch?->name ?? '—'))
                ->editColumn('type', fn (InventoryMovement $m) => '<span class="badge '.$m->type->badge().'">'.e($m->type->label()).'</span>')
                ->editColumn('quantity', fn (InventoryMovement $m) => '<span class="'.($m->type->direction() > 0 ? 'text-success' : 'text-danger').' fw-semibold">'.($m->type->direction() > 0 ? '+' : '-').e(InventoryQty::show(abs((float) $m->quantity))).' '.e($m->item->unit).'</span>')
                ->editColumn('balance_after', fn (InventoryMovement $m) => e(InventoryQty::show($m->balance_after)))
                ->editColumn('value_change', fn (InventoryMovement $m) => money($m->value_change))
                ->addColumn('batch', fn (InventoryMovement $m) => e($m->batch?->label() ?? '—'))
                ->editColumn('reason', fn (InventoryMovement $m) => e($m->reason ?? '—'))
                ->addColumn('user', fn (InventoryMovement $m) => e($m->user?->name ?? '—'))
                ->addColumn('actions', function (InventoryMovement $m) use ($canReverse) {
                    if ($m->type === InventoryMovementType::UsageReversal) {
                        return '<span class="badge bg-light text-dark border">'.e(__('Reversal')).'</span>';
                    }
                    if ($m->type !== InventoryMovementType::Usage) {
                        return '';
                    }
                    if ($m->reversal !== null) {
                        return '<span class="badge bg-light text-dark border">'.e(__('Reversed')).'</span>';
                    }

                    return $canReverse && InventoryScope::allows((int) $m->branch_id)
                        ? '<button type="button" class="btn btn-sm btn-outline-secondary js-reverse-usage" data-url="'.e(route('inventory.movements.reverse', $m)).'" data-item="'.e($m->item->name).'" data-qty="'.e(InventoryQty::show(abs((float) $m->quantity))).'">'.e(__('Reverse')).'</button>'
                        : '';
                })
                ->filterColumn('item', fn ($q, $kw) => $q->whereHas('item', fn ($i) => $i->withTrashed()->where(fn ($w) => $w->where('name', 'like', "%{$kw}%")->orWhere('sku', 'like', "%{$kw}%"))))
                ->orderColumn('item', fn ($q, $dir) => $q->orderBy('item_id', $dir))
                ->orderColumn('branch', fn ($q, $dir) => $q->orderBy('branch_id', $dir))
                ->orderColumn('batch', fn ($q, $dir) => $q->orderBy('batch_id', $dir))
                ->orderColumn('user', fn ($q, $dir) => $q->orderBy('user_id', $dir))
                ->rawColumns(['item', 'type', 'quantity', 'actions'])
                ->toJson();
        }

        return view('inventory.movements', [
            'items' => InventoryItem::withTrashed()->orderBy('name')->get(['id', 'name', 'sku']),
            'types' => InventoryMovementType::options(),
            'multi' => InventoryScope::branches()->count() > 1,
            'canReverse' => $canReverse,
        ]);
    }

    /** Undo one usage row (a new linked row; the original stays). Once only, enforced under the stock row lock. */
    public function reverseUsage(ReverseUsageRequest $request, InventoryMovement $movement): RedirectResponse
    {
        abort_unless(InventoryScope::allows((int) $movement->branch_id), 403);
        $this->stock->reverseUsage($movement, $request->validated('reason'), $request->validated('date'));

        return redirect()->route('inventory.movements.index')->with('success', 'Usage reversed: the stock is back on the shelf at the value it left with.');
    }

    public function createUsage(): View
    {
        return view('inventory.usage', [
            'items' => InventoryItem::query()->active()->orderBy('name')->get(),
            'branch' => app(CurrentBranch::class)->model(),
        ]);
    }

    public function storeUsage(UsageRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $moved = $this->stock->usage($data['lines'], $data['date'], $data['notes'] ?? null);

        return redirect()->route('inventory.usage.create')->with('success', $moved->pluck('item_id')->unique()->count().' item(s) recorded as used.');
    }

    public function createAdjustment(): View
    {
        return view('inventory.adjustment', [
            'items' => InventoryItem::query()->orderBy('name')->get(),
            'types' => InventoryMovementType::adjustments(),
            'branch' => app(CurrentBranch::class)->model(),
            'batches' => InventoryBatch::query()->where('branch_id', app(CurrentBranch::class)->writeId())->where('quantity', '>', 0)
                ->orderByRaw('expiry_date IS NULL')->orderBy('expiry_date')->get(['id', 'item_id', 'batch_no', 'expiry_date', 'quantity']),
        ]);
    }

    public function storeAdjustment(AdjustmentRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $type = InventoryMovementType::from($data['type']);
        $this->stock->adjust($type, $data, $data['reason'], $data['date']);

        return redirect()->route('inventory.movements.index')->with('success', $type->label().' recorded.');
    }
}
