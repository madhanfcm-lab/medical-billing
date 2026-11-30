<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One medicine of a dispensing: what was handed over (whole prescribing units), what left the shelf, and the price it was sold at. Never edited. */
class DispensingLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stock_quantity' => 'decimal:3', 'unit_price' => 'decimal:2', 'gst_percent' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('A dispensed line cannot be changed.'));
        static::deleting(fn () => throw new \LogicException('A dispensed line cannot be deleted.'));
    }

    public function dispensing(): BelongsTo
    {
        return $this->belongsTo(Dispensing::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PatientPrescriptionItem::class, 'prescription_item_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(DispensingBatch::class)->orderBy('id');
    }

    /** The bill line this was sold on (once billed). */
    public function invoiceItem(): HasOne
    {
        return $this->hasOne(InvoiceItem::class, 'dispensing_line_id');
    }

    public function lineTotal(): float
    {
        return $this->quantity * (float) $this->unit_price;
    }
}
