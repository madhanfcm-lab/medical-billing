<?php

namespace App\Services;

use App\Enums\InventoryMovementType;
use App\Enums\InventoryPurchaseStatus;
use App\Models\InventoryBatch;
use App\Models\InventoryPurchase;
use App\Models\InventoryPurchaseReturn;
use App\Support\InventoryQty;
use Illuminate\Support\Facades\DB;

/**
 * Sends received goods back to the supplier (PLAN 6.1). The stock leaves at the CURRENT MOVING AVERAGE (after mixed receipts there is
 * no single "that purchase's stock"), through the same outflow helper as every other removal, so the last unit takes all remaining value.
 * The supplier's credit is quantity x the purchase line cost; credit minus carrying value is the "price difference" the profit and loss shows.
 *
 * Limits per line: quantity received on the line minus what earlier returns already took back, and the stock on hand (consumed stock
 * cannot be returned, whatever the "allow negative stock" setting says). Lock order: the purchase row, then the stock rows (item order),
 * the same as receiving, so two returns of one purchase queue up and the limit check below cannot race.
 */
class InventoryPurchaseReturnService
{
    public const NUMBER_TYPE = 'inventory_purchase_return';

    public function __construct(private readonly InventoryStockService $stock, private readonly NumberGenerator $numbers) {}

    /**
     * What can still go back, per purchase line: received minus already returned (thousandths).
     *
     * @return array<int, int> purchase_item_id => milli-units
     */
    public function returnable(InventoryPurchase $purchase): array
    {
        $returned = DB::table('inventory_purchase_return_items')->whereIn('purchase_item_id', $purchase->items()->pluck('id'))
            ->selectRaw('purchase_item_id, SUM(quantity) as qty')->groupBy('purchase_item_id')->pluck('qty', 'purchase_item_id');

        $out = [];
        foreach ($purchase->items()->get() as $line) {
            $out[$line->id] = max(0, InventoryQty::milli($line->quantity) - InventoryQty::milli($returned[$line->id] ?? 0));
        }

        return $out;
    }

    /**
     * @param  array{return_date: string, credit_note_no?: ?string, reason: string, notes?: ?string, lines: list<array{purchase_item_id: int, quantity: string|float|int}>}  $data
     */
    public function create(InventoryPurchase $purchase, array $data): InventoryPurchaseReturn
    {
        if (trim((string) ($data['reason'] ?? '')) === '') {
            throw $this->stock->fail('Please give a reason for the return.');
        }
        if (count($data['lines'] ?? []) === 0) {
            throw $this->stock->fail('Add at least one item to return.');
        }

        return DB::transaction(function () use ($purchase, $data) {
            // 1. lock the purchase first: concurrent returns of the same purchase are serialised here
            $locked = InventoryPurchase::withoutGlobalScopes()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== InventoryPurchaseStatus::Received) {
                throw $this->stock->fail("{$locked->purchase_number} has not been received, so nothing can be returned from it.");
            }
            $branch = $this->stock->branch($locked->branch_id);
            if ($branch->organization_id !== $locked->organization_id) {
                throw $this->stock->fail('That purchase is not available.');
            }
            if ($data['return_date'] < $locked->received_on?->toDateString()) {
                throw $this->stock->fail('The return cannot be dated before the goods were received.');
            }

            // 2. the lines, one per purchase line, with their items
            $lines = $locked->items()->with('item')->get()->keyBy('id');
            $asked = [];
            foreach ($data['lines'] as $l) {
                $id = (int) $l['purchase_item_id'];
                if (! $lines->has($id)) {
                    throw $this->stock->fail('One of the lines does not belong to this purchase.');
                }
                if (isset($asked[$id])) {
                    throw $this->stock->fail('Each purchase line can appear only once in a return.');
                }
                $milli = InventoryQty::milli($l['quantity'] ?? 0);
                if ($milli <= 0) {
                    throw $this->stock->fail('Return quantities must be more than zero.');
                }
                $asked[$id] = $milli;
            }

            // 3. lock the stock rows of the items (fixed order), then check the limits against the locked state
            $prepared = [];
            foreach ($asked as $id => $milli) {
                $prepared[] = [$lines[$id]->item, $milli, $lines[$id]];
            }
            usort($prepared, fn ($a, $z) => $a[0]->id <=> $z[0]->id);
            $this->stock->lockAll($prepared, $branch);

            $left = $this->returnable($locked);
            foreach ($prepared as [$item, $milli, $line]) {
                if ($milli > ($left[$line->id] ?? 0)) {
                    $back = InventoryQty::milli($line->quantity) - ($left[$line->id] ?? 0);
                    throw $this->stock->fail('Only '.InventoryQty::show(InventoryQty::column($left[$line->id] ?? 0))." {$item->unit} of {$item->name} can still be returned from {$locked->purchase_number} (received ".InventoryQty::show($line->quantity).', already returned '.InventoryQty::show(InventoryQty::column($back)).').');
                }
                $onHand = InventoryQty::milli($this->stock->lockStock($item->id, $branch)->quantity);
                if ($milli > $onHand) {
                    throw $this->stock->fail('Only '.InventoryQty::show(InventoryQty::column(max(0, $onHand)))." {$item->unit} of {$item->name} is in stock at {$branch->name}: stock that has been used cannot be returned.");
                }
            }

            // 4. the document, then the ledger rows
            $return = new InventoryPurchaseReturn([
                'return_date' => $data['return_date'], 'credit_note_no' => $data['credit_note_no'] ?? null,
                'reason' => mb_substr(trim($data['reason']), 0, 255), 'notes' => $data['notes'] ?? null,
            ]);
            $return->forceFill([
                'organization_id' => $branch->organization_id, 'branch_id' => $branch->id, 'purchase_id' => $locked->id,
                'return_number' => $this->numbers->next(self::NUMBER_TYPE, (string) setting('inventory_return_prefix', 'PRT')),
            ])->save();

            [$credit, $carrying] = [0, 0];
            foreach ($prepared as [$item, $milli, $line]) {
                $lineCredit = InventoryQty::value($milli, to_paise($line->unit_cost));
                $outs = $this->stock->applyOut($item, $branch, InventoryMovementType::PurchaseReturn, $milli, [
                    'return_id' => $return->id, 'credit_paise' => $lineCredit, 'date' => $data['return_date'],
                    'reason' => 'Return '.$return->return_number.' of '.$locked->purchase_number.': '.$return->reason,
                    'batch_id' => $this->lotOf($line, $branch->id, $milli),
                ]);
                $lineCarrying = $outs->sum(fn ($m) => abs(to_paise($m->value_change)));
                $return->items()->create([
                    'purchase_item_id' => $line->id, 'item_id' => $item->id, 'quantity' => InventoryQty::column($milli), 'unit_cost' => $line->unit_cost,
                    'credit_value' => from_paise($lineCredit), 'carrying_value' => from_paise($lineCarrying), 'price_difference' => from_paise($lineCredit - $lineCarrying),
                ]);
                $credit += $lineCredit;
                $carrying += $lineCarrying;
            }

            $return->forceFill(['credit_value' => from_paise($credit), 'carrying_value' => from_paise($carrying), 'price_difference' => from_paise($credit - $carrying)])->save();

            return $return->load('items.item', 'purchase');
        });
    }

    /** The lot the purchase line came in, when it still holds enough; otherwise null (the usual earliest-expiry-first choice applies). */
    private function lotOf($line, int $branchId, int $milli): ?int
    {
        if (! $line->item->tracksLots() || ($line->batch_no === null && $line->expiry_date === null)) {
            return null;
        }
        $lot = InventoryBatch::withoutGlobalScopes()->where('branch_id', $branchId)->where('item_id', $line->item_id)
            ->when($line->batch_no === null, fn ($q) => $q->whereNull('batch_no'), fn ($q) => $q->where('batch_no', $line->batch_no))
            ->when($line->expiry_date === null, fn ($q) => $q->whereNull('expiry_date'), fn ($q) => $q->whereDate('expiry_date', $line->expiry_date->toDateString()))
            ->first();

        return $lot !== null && InventoryQty::milli($lot->quantity) >= $milli ? $lot->id : null;
    }
}
