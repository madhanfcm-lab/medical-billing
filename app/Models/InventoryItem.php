<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A supply or consumable the clinic stocks. Shared by every branch of the organization; quantities live in InventoryStock per branch. */
class InventoryItem extends Model
{
    use Auditable, BelongsToOrganization, SoftDeletes, TracksUser;

    protected $table = 'inventory_items';

    protected $fillable = ['category_id', 'sku', 'name', 'unit', 'min_stock', 'cost_price', 'track_batches', 'track_expiry', 'description', 'is_active'];

    /** Suggestions for the unit box (any short text is accepted). */
    public const UNITS = ['pcs', 'box', 'pack', 'bottle', 'tube', 'vial', 'ml', 'litre', 'g', 'kg', 'pair', 'roll', 'set'];

    protected function casts(): array
    {
        return [
            'min_stock' => 'decimal:3', 'cost_price' => 'decimal:2',
            'track_batches' => 'boolean', 'track_expiry' => 'boolean', 'is_active' => 'boolean',
        ];
    }

    public function auditLabel(): string
    {
        return $this->sku.' · '.$this->name;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(InventoryCategory::class, 'category_id')->withTrashed();
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(InventoryStock::class, 'item_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'item_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    /** True when stock of this item is split into lots (by batch number or expiry date). */
    public function tracksLots(): bool
    {
        return $this->track_batches || $this->track_expiry;
    }

    /** Once an item has history its lot rules are fixed, so the ledger and the lots can never disagree. */
    public function hasMovements(): bool
    {
        return InventoryMovement::withoutGlobalScopes()->where('item_id', $this->id)->exists();
    }
}
