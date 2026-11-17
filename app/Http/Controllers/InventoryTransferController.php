<?php

namespace App\Http\Controllers;

use App\Http\Requests\Inventory\TransferRequest;
use App\Models\InventoryItem;
use App\Models\InventoryTransfer;
use App\Services\InventoryTransferService;
use App\Support\CurrentBranch;
use App\Support\InventoryScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class InventoryTransferController extends Controller
{
    public function __construct(private readonly InventoryTransferService $transfers) {}

    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            $query = InventoryTransfer::query()->with(['fromBranch', 'toBranch'])->involving(InventoryScope::branchIds())->select('inventory_transfers.*')->withCount('items');

            return DataTables::eloquent($query)
                ->editColumn('transfer_number', fn (InventoryTransfer $t) => '<a href="'.route('inventory.transfers.show', $t).'" class="fw-semibold">'.e($t->transfer_number).'</a>')
                ->editColumn('transfer_date', fn (InventoryTransfer $t) => format_date($t->transfer_date))
                ->addColumn('from', fn (InventoryTransfer $t) => e($t->fromBranch->name))
                ->addColumn('to', fn (InventoryTransfer $t) => e($t->toBranch->name))
                ->orderColumn('from', fn ($q, $dir) => $q->orderBy('from_branch_id', $dir))
                ->orderColumn('to', fn ($q, $dir) => $q->orderBy('to_branch_id', $dir))
                ->filterColumn('from', fn ($q, $kw) => $q->whereHas('fromBranch', fn ($b) => $b->where('name', 'like', "%{$kw}%")))
                ->filterColumn('to', fn ($q, $kw) => $q->whereHas('toBranch', fn ($b) => $b->where('name', 'like', "%{$kw}%")))
                ->rawColumns(['transfer_number'])
                ->toJson();
        }

        return view('inventory.transfers.index');
    }

    public function create(Request $request): View
    {
        $branches = $request->user()->accessibleBranches();

        return view('inventory.transfers.create', [
            'branches' => $branches,
            'from' => $branches->firstWhere('id', app(CurrentBranch::class)->writeId())?->id ?? $branches->first()?->id,
            'items' => InventoryItem::query()->active()->orderBy('name')->get(),
        ]);
    }

    public function store(TransferRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $transfer = $this->transfers->transfer((int) $data['from_branch_id'], (int) $data['to_branch_id'], $data);

        return redirect()->route('inventory.transfers.show', $transfer)->with('success', "{$transfer->transfer_number}: stock moved from {$transfer->fromBranch->name} to {$transfer->toBranch->name}.");
    }

    public function show(InventoryTransfer $transfer): View
    {
        $this->authorize('view', $transfer);

        return view('inventory.transfers.show', ['transfer' => $transfer->load(['fromBranch', 'toBranch', 'items.item', 'creator'])]);
    }
}
