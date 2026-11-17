<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stock moved from one branch to another. Belongs to the organization (it touches two branches), so who may see it is decided
 * by InventoryTransferPolicy and by the scopeInvolving() filter on lists.
 */
class InventoryTransfer extends Model
{
    use Auditable, BelongsToOrganization, TracksUser;

    protected $table = 'inventory_transfers';

    protected $fillable = ['transfer_date', 'notes'];

    protected function casts(): array
    {
        return ['transfer_date' => 'date:Y-m-d'];
    }

    public function auditLabel(): string
    {
        return $this->transfer_number;
    }

    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryTransferItem::class, 'transfer_id');
    }

    /** Transfers that leave or enter any of the given branches. @param  list<int>  $branchIds */
    public function scopeInvolving($q, array $branchIds)
    {
        return $q->where(fn ($w) => $w->whereIn('from_branch_id', $branchIds)->orWhereIn('to_branch_id', $branchIds));
    }
}
