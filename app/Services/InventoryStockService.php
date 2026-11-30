<?php

namespace App\Services;

use App\Enums\InventoryMovementType;
use App\Models\Branch;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryStock;
use App\Models\Setting;
use App\Support\CurrentBranch;
use App\Support\InventoryQty;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place stock changes. Every change is an appended InventoryMovement plus an update of the cached
 * InventoryStock (and InventoryBatch) balance, inside one transaction, while the (branch, item) stock row is locked
 * with SELECT ... FOR UPDATE so two desks cannot corrupt a balance.
 *
 * Valuation is MOVING WEIGHTED AVERAGE COST per item per branch: stock "value" goes up by what was paid on every
 * receipt and down by (quantity x current average) on every removal. A removal that empties the shelf takes all
 * the remaining value, so no rounding paisa is ever left behind or lost. Transfers move the value at cost.
 *
 * Quantities are integer thousandths and money integer paise (InventoryQty); nothing here is a float.
 * Public entry points open their own transaction; applyIn()/applyOut() must be called inside one (callers lock first via lockAll()).
 */
class InventoryStockService
{
    public const SETTING_ALLOW_NEGATIVE = 'inventory_allow_negative_stock';

    public const SETTING_EXPIRY_DAYS = 'inventory_expiry_warning_days';

    /** Negative stock is refused unless the clinic switched it on in Stock settings. */
    public function allowNegative(): bool
    {
        return in_array((string) Setting::get(self::SETTING_ALLOW_NEGATIVE, '0'), ['1', 'true'], true);
    }

    public function expiryWarningDays(): int
    {
        return max(1, min(365, (int) Setting::get(self::SETTING_EXPIRY_DAYS, 30)));
    }

    // ---------------------------------------------------------------- public operations

    /**
     * Record stock used up. Each line: item_id, quantity, optional batch_id (default: earliest expiry first, expired lots never used).
     *
     * @param  list<array<string, mixed>>  $lines
     * @return Collection<int, InventoryMovement>
     */
    public function usage(array $lines, ?string $date = null, ?string $reason = null, ?int $branchId = null): Collection
    {
        return DB::transaction(function () use ($lines, $date, $reason, $branchId) {
            $branch = $this->branch($branchId);
            $prepared = $this->prepare($lines, $branch);
            $this->lockAll($prepared, $branch);

            $out = collect();
            foreach ($prepared as [$item, $milli, $line]) {
                $out = $out->merge($this->applyOut($item, $branch, InventoryMovementType::Usage, $milli, ['batch_id' => $line['batch_id'] ?? null, 'reason' => $reason, 'date' => $date]));
            }

            return $out;
        });
    }

    /**
     * A manual change with a reason: stock added, removed, damaged, expired or a count correction.
     *
     * @param  array<string, mixed>  $line  item_id, quantity, optional unit_cost, batch_id (removals), batch_no / expiry_date (additions)
     * @return Collection<int, InventoryMovement>
     */
    public function adjust(InventoryMovementType $type, array $line, string $reason, ?string $date = null, ?int $branchId = null): Collection
    {
        if (! in_array($type, InventoryMovementType::adjustments(), true)) {
            throw $this->fail('That is not a stock adjustment type.');
        }
        if (trim($reason) === '') {
            throw $this->fail('Please give a reason for the adjustment.');
        }

        return DB::transaction(function () use ($type, $line, $reason, $date, $branchId) {
            $branch = $this->branch($branchId);
            $prepared = $this->prepare([$line], $branch, activeOnly: false);
            $this->lockAll($prepared, $branch);
            [$item, $milli] = $prepared[0];
            $ctx = ['reason' => $reason, 'date' => $date, 'batch_id' => $line['batch_id'] ?? null, 'batch_no' => $line['batch_no'] ?? null, 'expiry_date' => $line['expiry_date'] ?? null];

            if ($type->direction() > 0) {
                $cost = isset($line['unit_cost']) && $line['unit_cost'] !== '' ? to_paise($line['unit_cost']) : to_paise($item->cost_price);

                return collect([$this->applyIn($item, $branch, $type, $milli, $cost, $ctx)]);
            }

            return $this->applyOut($item, $branch, $type, $milli, $ctx);
        });
    }

    /**
     * Undo one usage row: the stock comes back at the value that row took out (so the consumption cost is reduced by exactly that
     * amount, in the period of the reversal), into the same lot. The original row is never edited; the reversal is a new linked row.
     * A usage row can be reversed once: the stock row is locked first, so the check cannot race, and reversal_of_id is UNIQUE as a backstop.
     */
    public function reverseUsage(InventoryMovement $usage, string $reason, ?string $date = null): InventoryMovement
    {
        if (trim($reason) === '') {
            throw $this->fail('Please give a reason for reversing this usage.');
        }

        try {
            return DB::transaction(function () use ($usage, $reason, $date) {
                $original = InventoryMovement::withoutGlobalScopes()->find($usage->id);
                if ($original === null || $original->type !== InventoryMovementType::Usage) {
                    throw $this->fail('Only a usage entry can be reversed.');
                }
                $branch = $this->branch($original->branch_id);
                if ($branch->organization_id !== $original->organization_id) {
                    throw $this->fail('That entry is not available.');
                }
                $date = filled($date) ? substr($date, 0, 10) : today()->toDateString();
                if ($date < $original->occurred_on->toDateString()) {
                    throw $this->fail('The reversal cannot be dated before the usage it undoes.');
                }

                $item = InventoryItem::withoutGlobalScopes()->where('organization_id', $branch->organization_id)->findOrFail($original->item_id);
                $this->lockStock($item->id, $branch);   // lock first: everything below is serialised with every other change to this item and branch

                // A locking read, not exists(): a plain read here still sees the REPEATABLE-READ snapshot taken before the lock was granted, so it would
                // miss a reversal the other process has just committed (MySQL parallel check: 5 of 6 workers hit the unique key and returned a 500).
                if (InventoryMovement::withoutGlobalScopes()->where('reversal_of_id', $original->id)->lockForUpdate()->first(['id']) !== null) {
                    throw $this->fail('This usage has already been reversed. A usage entry can be reversed only once.');
                }

                return $this->applyIn($item, $branch, InventoryMovementType::UsageReversal, abs(InventoryQty::milli($original->quantity)), 0, [
                    'value_paise' => abs(to_paise($original->value_change)), 'reversal_of_id' => $original->id,
                    'restore_batch_id' => $original->batch_id, 'skip_lot' => true,
                    'reason' => 'Reversal of usage #'.$original->id.': '.$reason, 'date' => $date,
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            // Backstop only: the locking read above normally answers first. The unique key on reversal_of_id still guarantees one reversal.
            if (str_contains($e->getMessage(), 'reversal_of_id')) {
                throw $this->fail('This usage has already been reversed. A usage entry can be reversed only once.');
            }

            throw $e;
        }
    }

    // ---------------------------------------------------------------- building blocks (call inside a transaction)

    /** @param  array<string, mixed>  $ctx  batch_no, expiry_date, reason, date, purchase_id, transfer_id, related_movement_id, value_paise */
    public function applyIn(InventoryItem $item, Branch $branch, InventoryMovementType $type, int $milli, int $costPaise, array $ctx = []): InventoryMovement
    {
        if ($milli <= 0) {
            throw $this->fail('The quantity must be more than zero.');
        }
        $stock = $this->lockStock($item->id, $branch);

        $batch = null;
        if (isset($ctx['restore_batch_id'])) {
            // a usage reversal puts the stock back into the very lot it was taken from (locked like any lot change)
            $batch = InventoryBatch::withoutGlobalScopes()->where('branch_id', $branch->id)->where('item_id', $item->id)->lockForUpdate()->find($ctx['restore_batch_id']);
            if ($batch !== null) {
                $batch->quantity = InventoryQty::column(InventoryQty::milli($batch->quantity) + $milli);
                $batch->save();
            }
        } elseif ($item->tracksLots() && ! ($ctx['skip_lot'] ?? false)) {
            $batchNo = filled($ctx['batch_no'] ?? null) ? trim((string) $ctx['batch_no']) : null;
            $expiry = filled($ctx['expiry_date'] ?? null) ? substr((string) $ctx['expiry_date'], 0, 10) : null;
            if ($item->track_batches && $batchNo === null) {
                throw $this->fail("{$item->name} is tracked by batch: please enter the batch number.");
            }
            if ($item->track_expiry && $expiry === null) {
                throw $this->fail("{$item->name} is tracked by expiry: please enter the expiry date.");
            }
            $batch = $this->lot($item, $branch, $batchNo, $expiry);
            $batch->quantity = InventoryQty::column(InventoryQty::milli($batch->quantity) + $milli);
            $batch->save();
        }

        $value = $ctx['value_paise'] ?? InventoryQty::value($milli, $costPaise);

        return $this->post($stock, $item, $branch, $type, $milli, $value, $batch, $ctx);
    }

    /**
     * Take stock out, refusing to go below zero unless the clinic allows it. Splits across lots (earliest expiry first).
     *
     * @param  array<string, mixed>  $ctx  batch_id, reason, date, purchase_id, transfer_id
     * @return Collection<int, InventoryMovement>
     */
    public function applyOut(InventoryItem $item, Branch $branch, InventoryMovementType $type, int $milli, array $ctx = []): Collection
    {
        if ($milli <= 0) {
            throw $this->fail('The quantity must be more than zero.');
        }
        $stock = $this->lockStock($item->id, $branch);
        $onHand = InventoryQty::milli($stock->quantity);
        // Dispensing to a patient never drives stock below zero, whatever the clinic's stock setting says (ctx forbid_negative).
        $negativeOk = ! ($ctx['forbid_negative'] ?? false) && $this->allowNegative();

        if (! $negativeOk && $milli > $onHand) {
            throw $this->fail("Not enough {$item->name} at {$branch->name}: ".InventoryQty::show($stock->quantity)." {$item->unit} in stock, ".InventoryQty::show(InventoryQty::column($milli))." {$item->unit} needed.");
        }

        $allocations = $this->allocate($item, $branch, $type, $milli, $ctx['batch_id'] ?? null, $negativeOk);

        // what the stock being removed was worth: the average cost of what is on the shelf; anything beyond the shelf uses the item's usual cost
        $covered = max(0, min($milli, $onHand));
        $value = $covered > 0 ? InventoryQty::share(to_paise($stock->value), $covered, $onHand) : 0;
        $value += InventoryQty::value($milli - $covered, to_paise($item->cost_price));

        $movements = collect();
        $valueLeft = $value;
        $credit = $ctx['credit_paise'] ?? null;   // purchase returns: what the supplier credits for the whole removal, split over the rows like the value
        $creditLeft = $credit;
        foreach ($allocations as $i => [$batch, $part]) {
            $last = $i === array_key_last($allocations);
            $share = $last ? $valueLeft : InventoryQty::share($value, $part, $milli);
            $valueLeft -= $share;
            $row = $ctx;
            if ($credit !== null) {
                $rowCredit = $last ? $creditLeft : InventoryQty::share($credit, $part, $milli);
                $creditLeft -= $rowCredit;
                $row['row_credit'] = $rowCredit;
                $row['row_difference'] = $rowCredit - $share;
            }
            if ($batch) {
                $batch->quantity = InventoryQty::column(InventoryQty::milli($batch->quantity) - $part);
                $batch->save();
            }
            $movements->push($this->post($stock, $item, $branch, $type, -$part, -$share, $batch, $row));
        }

        return $movements;
    }

    /**
     * Lock the stock rows for the lines in a fixed order (item, then branch) so two operations touching the same rows can never deadlock.
     *
     * @param  list<array{0: InventoryItem, 1: int, 2?: array}>  $prepared
     * @param  list<Branch>|Branch  $branches
     */
    public function lockAll(array $prepared, Branch|array $branches): void
    {
        $branches = $branches instanceof Branch ? [$branches] : $branches;
        $pairs = [];
        foreach ($prepared as [$item]) {
            foreach ($branches as $b) {
                $pairs[$item->id.'-'.$b->id] = [$item->id, $b];
            }
        }
        uasort($pairs, fn ($a, $z) => [$a[0], $a[1]->id] <=> [$z[0], $z[1]->id]);
        foreach ($pairs as [$itemId, $b]) {
            $this->lockStock($itemId, $b);
        }
    }

    /** The (branch, item) balance row, created on first use and locked FOR UPDATE until the transaction ends. */
    public function lockStock(int $itemId, Branch $branch): InventoryStock
    {
        // Lock first, create only when missing: creating before locking makes MySQL take a shared lock on an existing row, and two
        // operations on the same stock then deadlock trying to upgrade it (found by the parallel MySQL check).
        $find = fn () => InventoryStock::withoutGlobalScopes()->where('branch_id', $branch->id)->where('item_id', $itemId)->lockForUpdate()->first();

        $stock = $find();
        if ($stock === null) {
            DB::table('inventory_stocks')->insertOrIgnore([
                'organization_id' => $branch->organization_id, 'branch_id' => $branch->id, 'item_id' => $itemId,
                'quantity' => '0.000', 'value' => '0.00', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $stock = $find();
        }

        return $stock ?? throw new \RuntimeException('Could not lock the stock row.');
    }

    /** The branch an operation works in: the one given, else the one the person is working in. It must be an active branch of this organization. */
    public function branch(?int $branchId): Branch
    {
        $branchId ??= app(CurrentBranch::class)->writeId();
        $branch = $branchId ? Branch::query()->active()->find($branchId) : null;
        if ($branch === null) {
            throw $this->fail('That branch is not available.');
        }

        return $branch;
    }

    /**
     * Load and check the items of some lines for a branch.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{0: InventoryItem, 1: int, 2: array<string, mixed>}>
     */
    public function prepare(array $lines, Branch $branch, bool $activeOnly = true): array
    {
        $items = InventoryItem::withoutGlobalScopes()->where('organization_id', $branch->organization_id)
            ->whereIn('id', array_filter(array_column($lines, 'item_id')))->get()->keyBy('id');

        $prepared = [];
        foreach ($lines as $line) {
            $item = $items->get((int) ($line['item_id'] ?? 0));
            if ($item === null || ($activeOnly && ! $item->is_active)) {
                throw $this->fail('One of the items is not available. Pick an active item from the list.');
            }
            $milli = InventoryQty::milli($line['quantity'] ?? 0);
            if ($milli <= 0 || $milli > InventoryQty::milli(InventoryQty::MAX_LINE)) {
                throw $this->fail("Enter a quantity above zero for {$item->name}.");
            }
            $prepared[] = [$item, $milli, $line];
        }
        usort($prepared, fn ($a, $z) => $a[0]->id <=> $z[0]->id);

        return $prepared;
    }

    public function fail(string $message): ValidationException
    {
        return ValidationException::withMessages(['stock' => $message]);
    }

    // ---------------------------------------------------------------- internals

    /** Append the ledger row and move the cached balance. @param  array<string, mixed>  $ctx */
    private function post(InventoryStock $stock, InventoryItem $item, Branch $branch, InventoryMovementType $type, int $signedMilli, int $signedValue, ?InventoryBatch $batch, array $ctx): InventoryMovement
    {
        $newQty = InventoryQty::milli($stock->quantity) + $signedMilli;
        $stock->quantity = InventoryQty::column($newQty);
        $stock->value = from_paise(to_paise($stock->value) + $signedValue);
        $stock->save();

        return InventoryMovement::create([
            'organization_id' => $branch->organization_id, 'branch_id' => $branch->id, 'item_id' => $item->id, 'batch_id' => $batch?->id,
            'type' => $type, 'quantity' => InventoryQty::column($signedMilli),
            'unit_cost' => from_paise(InventoryQty::unitCost(abs($signedValue), abs($signedMilli))),
            'value_change' => from_paise($signedValue), 'balance_after' => InventoryQty::column($newQty),
            'occurred_on' => filled($ctx['date'] ?? null) ? substr((string) $ctx['date'], 0, 10) : today()->toDateString(),
            'reason' => isset($ctx['reason']) ? mb_substr((string) $ctx['reason'], 0, 255) : null,
            'purchase_id' => $ctx['purchase_id'] ?? null, 'transfer_id' => $ctx['transfer_id'] ?? null,
            'related_movement_id' => $ctx['related_movement_id'] ?? null, 'user_id' => Auth::id(),
            'return_id' => $ctx['return_id'] ?? null, 'reversal_of_id' => $ctx['reversal_of_id'] ?? null,
            'credit_value' => isset($ctx['row_credit']) ? from_paise($ctx['row_credit']) : null,
            'price_difference' => isset($ctx['row_difference']) ? from_paise($ctx['row_difference']) : null,
        ]);
    }

    /** Find (or open) the lot a receipt goes into. The stock row is already locked, so this cannot race. */
    private function lot(InventoryItem $item, Branch $branch, ?string $batchNo, ?string $expiry): InventoryBatch
    {
        $found = InventoryBatch::withoutGlobalScopes()->where('branch_id', $branch->id)->where('item_id', $item->id)
            ->when($batchNo === null, fn ($q) => $q->whereNull('batch_no'), fn ($q) => $q->where('batch_no', $batchNo))
            ->when($expiry === null, fn ($q) => $q->whereNull('expiry_date'), fn ($q) => $q->whereDate('expiry_date', $expiry))
            ->lockForUpdate()->first();

        return $found ?? InventoryBatch::withoutGlobalScopes()->create([
            'organization_id' => $branch->organization_id, 'branch_id' => $branch->id, 'item_id' => $item->id,
            'batch_no' => $batchNo, 'expiry_date' => $expiry, 'quantity' => '0.000',
        ]);
    }

    /**
     * Decide which lots a removal draws from: the one asked for, else earliest expiry first. Lots past their expiry date are
     * skipped for ordinary use (usage, transfers) but may be written off. Returns [lot|null, thousandths] pairs.
     *
     * @return list<array{0: InventoryBatch|null, 1: int}>
     */
    private function allocate(InventoryItem $item, Branch $branch, InventoryMovementType $type, int $milli, ?int $batchId, bool $negativeOk): array
    {
        if (! $item->tracksLots()) {
            return [[null, $milli]];
        }

        $lots = InventoryBatch::withoutGlobalScopes()->where('branch_id', $branch->id)->where('item_id', $item->id)->where('quantity', '>', 0)
            ->orderByRaw('expiry_date IS NULL')->orderBy('expiry_date')->orderBy('id')->lockForUpdate()->get();

        if ($batchId !== null) {
            $lots = $lots->where('id', $batchId)->values();
            if ($lots->isEmpty()) {
                throw $this->fail('That batch has no stock left at this branch.');
            }
        }
        if (! $type->mayUseExpiredStock()) {
            $lots = $lots->reject(fn (InventoryBatch $l) => $l->isExpired())->values();
        }

        $left = $milli;
        $plan = [];
        foreach ($lots as $lot) {
            $take = min($left, InventoryQty::milli($lot->quantity));
            if ($take > 0) {
                $plan[] = [$lot, $take];
                $left -= $take;
            }
            if ($left === 0) {
                break;
            }
        }

        if ($left > 0) {
            if (! $negativeOk || $batchId !== null) {
                $usable = $milli - $left;
                throw $this->fail('Only '.InventoryQty::show(InventoryQty::column($usable))." {$item->unit} of {$item->name} is usable at {$branch->name}"
                    .($type->mayUseExpiredStock() || $batchId !== null ? '.' : ' (expired batches are not used).'));
            }
            $plan[] = [null, $left];   // negative stock is allowed: the shortfall is recorded against no lot
        }

        return $plan;
    }
}
