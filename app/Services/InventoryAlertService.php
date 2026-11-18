<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Support\InventoryScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Low-stock, expired and soon-to-expire lists, and the stock valuation. All of them read only branches the person may see. */
class InventoryAlertService
{
    public function __construct(private readonly InventoryStockService $stock) {}

    /**
     * Active items at or below their minimum level in each branch (an item with no stock record counts as zero).
     *
     * @param  Collection<int, Branch>|null  $branches
     * @return Collection<int, object{item: InventoryItem, branch: Branch, quantity: string, min_stock: string}>
     */
    public function lowStock(?Collection $branches = null): Collection
    {
        $branches ??= InventoryScope::branches();
        $items = InventoryItem::query()->active()->where('min_stock', '>', 0)->with('category')->orderBy('name')->get();
        $qty = DB::table('inventory_stocks')->whereIn('branch_id', $branches->pluck('id'))->whereIn('item_id', $items->pluck('id'))
            ->get(['branch_id', 'item_id', 'quantity'])->keyBy(fn ($r) => $r->branch_id.'-'.$r->item_id);

        $rows = collect();
        foreach ($branches as $branch) {
            foreach ($items as $item) {
                $have = $qty->get($branch->id.'-'.$item->id)->quantity ?? '0.000';
                if ((float) $have <= (float) $item->min_stock) {
                    $rows->push((object) ['item' => $item, 'branch' => $branch, 'quantity' => $have, 'min_stock' => $item->min_stock]);
                }
            }
        }

        return $rows->sortBy(fn ($r) => (float) $r->quantity - (float) $r->min_stock)->values();
    }

    /**
     * Lots with stock left that have expired, or will within the warning window. Newest problem first is not useful: earliest expiry first.
     *
     * @param  Collection<int, Branch>|null  $branches
     * @return Collection<int, InventoryBatch>
     */
    public function expiring(?Collection $branches = null, ?int $days = null, bool $onlyExpired = false): Collection
    {
        $branches ??= InventoryScope::branches();
        $days ??= $this->stock->expiryWarningDays();
        $limit = $onlyExpired ? today()->subDay() : today()->addDays($days);

        return InventoryBatch::query()->whereIn('branch_id', $branches->pluck('id'))->where('quantity', '>', 0)
            ->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', $limit->toDateString())
            ->with(['item', 'branch'])->orderBy('expiry_date')->orderBy('id')->get()
            ->filter(fn (InventoryBatch $b) => $b->item?->deleted_at === null);
    }

    /** Stock value by item and branch (moving weighted average cost). Rows with nothing on the shelf are left out. */
    public function valuation(?Collection $branches = null, ?int $categoryId = null): Collection
    {
        $branches ??= InventoryScope::branches();

        return DB::table('inventory_stocks as s')
            ->join('inventory_items as i', 'i.id', '=', 's.item_id')
            ->join('branches as b', 'b.id', '=', 's.branch_id')
            ->leftJoin('inventory_categories as c', 'c.id', '=', 'i.category_id')
            ->whereIn('s.branch_id', $branches->pluck('id'))
            ->where(fn ($q) => $q->where('s.quantity', '!=', 0)->orWhere('s.value', '!=', 0))
            ->when($categoryId, fn ($q) => $q->where('i.category_id', $categoryId))
            ->orderBy('b.name')->orderBy('i.name')
            ->get(['s.branch_id', 'b.name as branch', 'i.id as item_id', 'i.sku', 'i.name', 'i.unit', 'c.name as category', 's.quantity', 's.value'])
            ->map(function ($r) {
                $r->avg_cost = (float) $r->quantity > 0 ? from_paise((int) round(to_paise($r->value) * 1000 / max(1, (int) round((float) $r->quantity * 1000)))) : '0.00';

                return $r;
            });
    }

    /** @return array{items: int, low: int, expired: int, expiring: int, attention: int, value: string} */
    public function summary(): array
    {
        $branches = InventoryScope::branches();
        $value = 0;
        foreach (DB::table('inventory_stocks')->whereIn('branch_id', $branches->pluck('id'))->pluck('value') as $v) {
            $value += to_paise($v);
        }
        $expiring = $this->expiring($branches);
        $low = $this->lowStock($branches)->count();
        $expired = $expiring->filter(fn ($b) => $b->isExpired())->count();
        $soon = $expiring->count() - $expired;

        // for the dashboard's "Needs attention": 'attention' is low stock + expired + expiring lots in the branches the person may see
        return [
            'items' => InventoryItem::query()->active()->count(),
            'low' => $low,
            'expired' => $expired,
            'expiring' => $soon,
            'attention' => $low + $expired + $soon,
            'value' => from_paise($value),
        ];
    }
}
