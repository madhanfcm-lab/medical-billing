<?php

namespace App\Services;

use App\Enums\InventoryMovementType;
use App\Models\InventoryBatch;
use App\Models\InventoryTransfer;
use App\Support\InventoryQty;
use Illuminate\Support\Facades\DB;

/**
 * Moves stock between two branches of the same organization. For every item there are two linked ledger rows (out of the
 * sending branch, into the receiving one, carrying the same lot and the cost the sender held it at) and both happen in one
 * transaction: either the whole transfer is recorded or nothing is. The stock rows of both branches are locked in a fixed order.
 * The goods arrive immediately (there is no "in transit" state).
 */
class InventoryTransferService
{
    public const NUMBER_TYPE = 'inventory_transfer';

    public function __construct(private readonly InventoryStockService $stock, private readonly NumberGenerator $numbers) {}

    /**
     * @param  array{transfer_date: string, notes?: ?string, lines: list<array<string, mixed>>}  $data  lines: item_id, quantity
     */
    public function transfer(int $fromBranchId, int $toBranchId, array $data): InventoryTransfer
    {
        if ($fromBranchId === $toBranchId) {
            throw $this->stock->fail('Choose a different branch to send the stock to.');
        }

        return DB::transaction(function () use ($fromBranchId, $toBranchId, $data) {
            $from = $this->stock->branch($fromBranchId);
            $to = $this->stock->branch($toBranchId);
            if ($from->organization_id !== $to->organization_id) {
                throw $this->stock->fail('Stock can only be moved between branches of the same clinic.');
            }

            $prepared = $this->stock->prepare($data['lines'], $from);
            $this->stock->lockAll($prepared, [$from, $to]);

            $transfer = new InventoryTransfer(['transfer_date' => $data['transfer_date'], 'notes' => $data['notes'] ?? null]);
            $transfer->forceFill([
                'organization_id' => $from->organization_id, 'from_branch_id' => $from->id, 'to_branch_id' => $to->id,
                'transfer_number' => $this->numbers->next(self::NUMBER_TYPE, (string) setting('inventory_transfer_prefix', 'TRF')),
            ])->save();

            foreach ($prepared as [$item, $milli]) {
                $outs = $this->stock->applyOut($item, $from, InventoryMovementType::TransferOut, $milli, [
                    'transfer_id' => $transfer->id, 'date' => $data['transfer_date'], 'reason' => 'Transfer '.$transfer->transfer_number.' to '.$to->name,
                ]);

                $valueMoved = 0;
                foreach ($outs as $out) {
                    $lot = $out->batch_id ? InventoryBatch::withoutGlobalScopes()->find($out->batch_id) : null;
                    if ($item->tracksLots() && $lot === null) {
                        throw $this->stock->fail("{$item->name} is not on hand in enough usable batches to transfer that quantity.");
                    }
                    $value = abs(to_paise($out->value_change));
                    $valueMoved += $value;
                    $this->stock->applyIn($item, $to, InventoryMovementType::TransferIn, abs(InventoryQty::milli($out->quantity)), 0, [
                        'transfer_id' => $transfer->id, 'related_movement_id' => $out->id, 'value_paise' => $value,
                        'batch_no' => $lot?->batch_no, 'expiry_date' => $lot?->expiry_date?->toDateString(),
                        'date' => $data['transfer_date'], 'reason' => 'Transfer '.$transfer->transfer_number.' from '.$from->name,
                    ]);
                }
                $transfer->items()->create(['item_id' => $item->id, 'quantity' => InventoryQty::column($milli), 'value' => from_paise($valueMoved)]);
            }

            return $transfer->load('items.item', 'fromBranch', 'toBranch');
        });
    }
}
