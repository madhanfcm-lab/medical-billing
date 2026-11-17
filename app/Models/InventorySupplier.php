<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventorySupplier extends Model
{
    use Auditable, BelongsToOrganization, SoftDeletes, TracksUser;

    protected $table = 'inventory_suppliers';

    protected $fillable = ['name', 'contact_person', 'phone', 'email', 'gstin', 'address', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(InventoryPurchase::class, 'supplier_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
