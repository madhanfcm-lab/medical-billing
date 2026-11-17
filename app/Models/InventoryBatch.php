<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One lot of an item in one branch. Only InventoryStockService writes it. */
class InventoryBatch extends Model
{
    use BelongsToBranch;

    protected $table = 'inventory_batches';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'expiry_date' => 'date:Y-m-d'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id')->withTrashed();
    }

    public function isExpired(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->lt(today());
    }

    public function label(): string
    {
        return trim(($this->batch_no ?: 'No batch no.').($this->expiry_date ? ' · exp '.format_date($this->expiry_date) : ''));
    }
}
