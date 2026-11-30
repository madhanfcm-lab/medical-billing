<?php

namespace App\Models;

use App\Enums\CarePlanItemStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One line of a care plan: what will be done, at what price. Reached only through its plan (which carries the clinic and branch). */
class CarePlanItem extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => CarePlanItemStatus::class, 'done_on' => 'date:Y-m-d', 'unit_price' => 'decimal:2', 'gst_percent' => 'decimal:2'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(CarePlan::class, 'care_plan_id');
    }

    public function invoiceItem(): HasOne
    {
        return $this->hasOne(InvoiceItem::class, 'care_plan_item_id');
    }

    public function isBilled(): bool
    {
        return $this->invoiceItem()->exists();
    }

    /** Line total before any bill-level discount: quantity x price plus GST. */
    public function total(): float
    {
        $net = $this->quantity * (float) $this->unit_price;

        return round($net + $net * (float) $this->gst_percent / 100, 2);
    }

    public function auditEvent(array $changes): string
    {
        return match (true) {
            ($changes['status'] ?? null) === CarePlanItemStatus::Done->value => 'done',
            ($changes['status'] ?? null) === CarePlanItemStatus::Cancelled->value => 'cancelled',
            default => 'updated',
        };
    }

    public function auditLabel(): string
    {
        return $this->description;
    }
}
