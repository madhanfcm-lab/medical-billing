<?php

namespace App\Services;

use App\Enums\InventoryMovementType;
use App\Enums\InventoryPurchaseStatus;
use App\Models\InventoryPurchase;
use App\Models\InventorySupplier;
use App\Support\InventoryQty;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Purchase entries and stock receiving. A purchase is saved as "awaiting delivery" (no stock yet) or received straight away;
 * receiving puts every line into the branch's stock at its cost and is done exactly once. Valuation uses the line
 * cost (before tax); the tax amount is kept separately on the purchase.
 */
class InventoryPurchaseService
{
    public const NUMBER_TYPE = 'inventory_purchase';

    public function __construct(private readonly InventoryStockService $stock, private readonly NumberGenerator $numbers) {}

    /**
     * @param  array{supplier_id: int, supplier_invoice_no?: ?string, purchase_date: string, tax_amount?: string|float|null, notes?: ?string, lines: list<array<string, mixed>>}  $data
     */
    public function create(array $data, bool $receiveNow = false, ?int $branchId = null): InventoryPurchase
    {
        return DB::transaction(function () use ($data, $receiveNow, $branchId) {
            $branch = $this->stock->branch($branchId);
            $supplier = InventorySupplier::withoutGlobalScopes()->where('organization_id', $branch->organization_id)->find($data['supplier_id']);
            if ($supplier === null || ! $supplier->is_active) {
                throw $this->stock->fail('Pick an active supplier.');
            }
            $prepared = $this->stock->prepare($data['lines'], $branch);

            $subtotal = 0;
            foreach ($prepared as [, $milli, $line]) {
                $subtotal += InventoryQty::value($milli, to_paise($line['unit_cost'] ?? 0));
            }
            $tax = to_paise($data['tax_amount'] ?? 0);

            $purchase = new InventoryPurchase([
                'supplier_id' => $supplier->id, 'supplier_invoice_no' => $data['supplier_invoice_no'] ?? null,
                'purchase_date' => $data['purchase_date'], 'notes' => $data['notes'] ?? null,
            ]);
            $purchase->forceFill([
                'organization_id' => $branch->organization_id, 'branch_id' => $branch->id,
                'purchase_number' => $this->numbers->next(self::NUMBER_TYPE, (string) setting('inventory_purchase_prefix', 'PUR')),
                'status' => InventoryPurchaseStatus::Ordered, 'subtotal' => from_paise($subtotal),
                'tax_amount' => from_paise($tax), 'total_amount' => from_paise($subtotal + $tax),
            ])->save();

            foreach ($prepared as [$item, $milli, $line]) {
                $cost = to_paise($line['unit_cost'] ?? 0);
                $purchase->items()->create([
                    'item_id' => $item->id, 'quantity' => InventoryQty::column($milli), 'unit_cost' => from_paise($cost),
                    'line_total' => from_paise(InventoryQty::value($milli, $cost)),
                    'batch_no' => $item->tracksLots() ? ($line['batch_no'] ?? null) : null,
                    'expiry_date' => $item->tracksLots() ? ($line['expiry_date'] ?? null) : null,
                ]);
            }

            return $receiveNow ? $this->receive($purchase, $data['purchase_date']) : $purchase->load('items.item', 'supplier');
        });
    }

    /** Put the purchase's goods into stock. Safe to call twice: the purchase row is locked and only an "awaiting" one is received. */
    public function receive(InventoryPurchase $purchase, ?string $receivedOn = null): InventoryPurchase
    {
        return DB::transaction(function () use ($purchase, $receivedOn) {
            $locked = InventoryPurchase::withoutGlobalScopes()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== InventoryPurchaseStatus::Ordered) {
                throw $this->stock->fail("{$locked->purchase_number} is already {$locked->status->label()}; it cannot be received again.");
            }
            $branch = $this->stock->branch($locked->branch_id);
            $items = $locked->items()->with('item')->orderBy('item_id')->get();
            $date = $receivedOn ?? today()->toDateString();

            $this->stock->lockAll($items->map(fn ($l) => [$l->item])->all(), $branch);
            foreach ($items as $line) {
                $this->stock->applyIn($line->item, $branch, InventoryMovementType::Receipt, InventoryQty::milli($line->quantity), to_paise($line->unit_cost), [
                    'batch_no' => $line->batch_no, 'expiry_date' => $line->expiry_date?->toDateString(), 'purchase_id' => $locked->id,
                    'reason' => 'Purchase '.$locked->purchase_number, 'date' => $date,
                ]);
            }

            $locked->status = InventoryPurchaseStatus::Received;
            $locked->received_on = $date;
            $locked->received_by = Auth::id();
            $locked->save();

            return $locked->load('items.item', 'supplier');
        });
    }

    /** Cancel a purchase that has not arrived. A received purchase cannot be cancelled: its stock is already in the ledger (correct it with an adjustment). */
    public function cancel(InventoryPurchase $purchase, string $reason): InventoryPurchase
    {
        return DB::transaction(function () use ($purchase, $reason) {
            $locked = InventoryPurchase::withoutGlobalScopes()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== InventoryPurchaseStatus::Ordered) {
                throw $this->stock->fail('Only a purchase that is still awaiting delivery can be cancelled.');
            }
            $locked->status = InventoryPurchaseStatus::Cancelled;
            $locked->cancel_reason = mb_substr($reason, 0, 255);
            $locked->save();

            return $locked;
        });
    }
}
