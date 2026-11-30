<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The batch (lot) a dispensed line was taken from, with the batch number and expiry as they were at that moment, and the stock movement it caused. */
class DispensingBatch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stock_quantity' => 'decimal:3', 'expiry_date' => 'date:Y-m-d'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('A dispensed batch record cannot be changed.'));
        static::deleting(fn () => throw new \LogicException('A dispensed batch record cannot be deleted.'));
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(InventoryMovement::class, 'movement_id');
    }
}
