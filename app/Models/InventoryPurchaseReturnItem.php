<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryPurchaseReturnItem extends Model
{
    public $timestamps = false;

    protected $table = 'inventory_purchase_return_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_cost' => 'decimal:2', 'credit_value' => 'decimal:2', 'carrying_value' => 'decimal:2', 'price_difference' => 'decimal:2'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id')->withTrashed();
    }

    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(InventoryPurchaseItem::class, 'purchase_item_id');
    }

    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(InventoryPurchaseReturn::class, 'return_id');
    }
}
