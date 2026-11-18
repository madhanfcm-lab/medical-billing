<?php

namespace App\Models;

use App\Enums\InventoryMovementType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Support\InventoryQty;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * One row of the stock ledger. Append-only: a mistake is fixed by a correction row, never by editing or deleting history.
 */
class InventoryMovement extends Model
{
    use Auditable, BelongsToBranch;

    public $timestamps = false;

    protected $table = 'inventory_movements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => InventoryMovementType::class, 'quantity' => 'decimal:3', 'unit_cost' => 'decimal:2',
            'value_change' => 'decimal:2', 'credit_value' => 'decimal:2', 'price_difference' => 'decimal:2', 'balance_after' => 'decimal:3', 'occurred_on' => 'date:Y-m-d', 'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $m) => $m->created_at ??= now());
        static::updating(fn () => throw new LogicException('Stock movements are a permanent record and cannot be changed. Record a correction instead.'));
        static::deleting(fn () => throw new LogicException('Stock movements are a permanent record and cannot be deleted. Record a correction instead.'));
    }

    public function auditLabel(): string
    {
        return $this->type->label().' · item #'.$this->item_id.' · '.InventoryQty::show($this->quantity);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id')->withTrashed();
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'batch_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(InventoryPurchase::class, 'purchase_id');
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(InventoryTransfer::class, 'transfer_id');
    }

    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(InventoryPurchaseReturn::class, 'return_id');
    }

    /** The usage_reversal row that undid this usage row, if any. */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    /** The usage row this reversal undid. */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }
}
