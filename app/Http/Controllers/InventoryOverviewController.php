<?php

namespace App\Http\Controllers;

use App\Models\InventoryCategory;
use App\Models\InventoryMovement;
use App\Services\InventoryAlertService;
use App\Services\InventoryStockService;
use App\Support\InventoryScope;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The read-only inventory pages: overview, alerts and valuation. */
class InventoryOverviewController extends Controller
{
    public function __construct(private readonly InventoryAlertService $alerts, private readonly InventoryStockService $stock) {}

    public function index(): View
    {
        $branches = InventoryScope::branches();

        return view('inventory.index', [
            'summary' => $this->alerts->summary(),
            'low' => $this->alerts->lowStock($branches)->take(8),
            'expiring' => $this->alerts->expiring($branches)->take(8),
            'recent' => InventoryMovement::query()->with(['item', 'user', 'branch'])->whereIn('branch_id', $branches->pluck('id'))->latest('id')->limit(8)->get(),
            'multi' => $branches->count() > 1,
        ]);
    }

    public function alerts(): View
    {
        $branches = InventoryScope::branches();
        $expiring = $this->alerts->expiring($branches);

        return view('inventory.alerts', [
            'low' => $this->alerts->lowStock($branches),
            'expired' => $expiring->filter(fn ($b) => $b->isExpired())->values(),
            'soon' => $expiring->reject(fn ($b) => $b->isExpired())->values(),
            'days' => $this->stock->expiryWarningDays(),
            'multi' => $branches->count() > 1,
        ]);
    }

    public function valuation(Request $request): View
    {
        $categoryId = $request->integer('category_id') ?: null;
        $rows = $this->alerts->valuation(InventoryScope::branches(), $categoryId);
        $paise = 0;
        foreach ($rows as $r) {
            $paise += to_paise($r->value);
        }

        return view('inventory.valuation', [
            'rows' => $rows, 'total' => from_paise($paise), 'categories' => InventoryCategory::query()->orderBy('name')->get(['id', 'name']),
            'categoryId' => $categoryId, 'multi' => InventoryScope::branches()->count() > 1,
        ]);
    }
}
