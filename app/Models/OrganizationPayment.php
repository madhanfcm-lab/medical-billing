<?php

namespace App\Models;

use App\Enums\PaymentMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money a customer paid the platform owner for their subscription. */
class OrganizationPayment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'date:Y-m-d', 'previous_paid_until' => 'date:Y-m-d', 'new_paid_until' => 'date:Y-m-d', 'covers_from' => 'date:Y-m-d', 'gst_percent' => 'decimal:2'];
    }

    /** "Cash", "UPI"… or "Online" for a payment made through the gateway. */
    public function getModeLabelAttribute(): string
    {
        return $this->mode === 'online' ? 'Online' : (PaymentMode::tryFrom($this->mode)?->label() ?? ucfirst($this->mode));
    }

    /** The amount before GST (the amount received includes it). */
    public function getTaxableAmountAttribute(): string
    {
        $gross = to_paise($this->amount);

        return from_paise((int) round($gross / (1 + (float) $this->gst_percent / 100)));
    }

    public function getGstAmountAttribute(): string
    {
        return from_paise(to_paise($this->amount) - to_paise($this->taxable_amount));
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withoutGlobalScopes();
    }
}
