<?php

namespace App\Models;

use App\Enums\InventoryPurchaseStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A purchase entry from a supplier. Receiving it puts the goods into the branch's stock (see InventoryPurchaseService). */
class InventoryPurchase extends Model
{
    use Auditable, BelongsToBranch, TracksUser;

    protected $table = 'inventory_purchases';

    protected $fillable = ['supplier_id', 'supplier_invoice_no', 'purchase_date', 'notes'];

    protected function casts(): array
    {
        return [
            'status' => InventoryPurchaseStatus::class, 'purchase_date' => 'date:Y-m-d', 'received_on' => 'date:Y-m-d',
            'subtotal' => 'decimal:2', 'tax_amount' => 'decimal:2', 'total_amount' => 'decimal:2',
        ];
    }

    public function auditLabel(): string
    {
        return $this->purchase_number;
    }

    public function auditEvent(array $changes): string
    {
        return match ($changes['status'] ?? null) {
            InventoryPurchaseStatus::Received->value => 'received',
            InventoryPurchaseStatus::Cancelled->value => 'cancelled',
            default => 'updated',
        };
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(InventorySupplier::class, 'supplier_id')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryPurchaseItem::class, 'purchase_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by')->withTrashed();
    }

    public function isOrdered(): bool
    {
        return $this->status === InventoryPurchaseStatus::Ordered;
    }

    public function returns(): HasMany
    {
        return $this->hasMany(InventoryPurchaseReturn::class, 'purchase_id');
    }
}
