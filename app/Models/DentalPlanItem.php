<?php

namespace App\Models;

use App\Enums\DentalPriority;
use App\Enums\DentalStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One procedure of a plan. Money columns are estimates until billed; billing goes through InvoiceService only
 * (see DentalBillingService), which stamps invoice_id / invoice_item_id so the procedure can be billed once.
 */
class DentalPlanItem extends Model
{
    use Auditable, BelongsToBranch, TracksUser;

    protected $fillable = ['service_id', 'doctor_id', 'description', 'teeth', 'priority', 'estimated_price', 'discount_amount', 'planned_date'];

    protected function casts(): array
    {
        return [
            'teeth' => 'array', 'status' => DentalStatus::class, 'priority' => DentalPriority::class,
            'estimated_price' => 'decimal:2', 'discount_amount' => 'decimal:2',
            'planned_date' => 'date:Y-m-d', 'completed_on' => 'date:Y-m-d',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(DentalPlan::class, 'dental_plan_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withTrashed();
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed();
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function netPaise(): int
    {
        return max(to_paise($this->estimated_price) - to_paise($this->discount_amount), 0);
    }

    /** Linked to an invoice that still counts (a cancelled invoice frees the procedure to be billed again). */
    public function isBilled(): bool
    {
        return $this->invoice_id !== null && ! ($this->invoice?->isCancelled() ?? false);
    }

    /** Approved, not cancelled and not on a live invoice. */
    public function isBillable(): bool
    {
        return $this->status->isBillable() && ! $this->isBilled();
    }

    public function scopeNotCancelled(Builder $q): Builder
    {
        return $q->where('status', '!=', DentalStatus::Cancelled->value);
    }

    public function auditLabel(): string
    {
        return $this->description;
    }

    public function auditEvent(array $changes): string
    {
        return ($changes['status'] ?? null) === DentalStatus::Completed->value ? 'completed' : (($changes['status'] ?? null) === DentalStatus::Cancelled->value ? 'cancelled' : 'updated');
    }
}
