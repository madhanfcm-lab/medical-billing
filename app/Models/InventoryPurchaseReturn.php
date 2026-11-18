<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Goods sent back to a supplier against one received purchase (see InventoryPurchaseReturnService). A permanent document:
 * it is never edited or deleted; its stock effect is in the ledger as purchase_return rows linked by return_id.
 */
class InventoryPurchaseReturn extends Model
{
    use Auditable, BelongsToBranch, TracksUser;

    protected $table = 'inventory_purchase_returns';

    protected $fillable = ['return_date', 'credit_note_no', 'reason', 'notes'];

    protected function casts(): array
    {
        return ['return_date' => 'date:Y-m-d', 'credit_value' => 'decimal:2', 'carrying_value' => 'decimal:2', 'price_difference' => 'decimal:2'];
    }

    public function auditLabel(): string
    {
        return $this->return_number;
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(InventoryPurchase::class, 'purchase_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryPurchaseReturnItem::class, 'return_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'return_id');
    }
}
