<?php

namespace App\Models;

use App\Enums\InvestigationCategory;
use App\Enums\InvestigationStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One test of a request: what was asked (a snapshot of the catalogue entry), its status, its result and the invoice line that billed it.
 * It has no clinic or branch of its own: it is only ever reached through its request, which is kept in the patient's clinic and branch.
 */
class InvestigationItem extends Model
{
    use Auditable;

    public const FLAGS = ['normal' => 'Normal', 'abnormal' => 'Abnormal', 'critical' => 'Critical'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'category' => InvestigationCategory::class, 'status' => InvestigationStatus::class, 'resulted_on' => 'date:Y-m-d', 'cancelled_at' => 'datetime',
            'unit_price' => 'decimal:2', 'gst_percent' => 'decimal:2',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(InvestigationRequest::class, 'investigation_request_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(PatientDocument::class, 'investigation_item_id')->latest('id');
    }

    public function invoiceItem(): HasOne
    {
        return $this->hasOne(InvoiceItem::class, 'investigation_item_id');
    }

    public function resultedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resulted_by')->withTrashed();
    }

    public function isBilled(): bool
    {
        return $this->invoiceItem()->exists();
    }

    public function isBillable(): bool
    {
        return $this->status !== InvestigationStatus::Cancelled && $this->unit_price !== null && ! $this->isBilled();
    }

    public function auditEvent(array $changes): string
    {
        return match (true) {
            ($changes['status'] ?? null) === InvestigationStatus::Resulted->value => 'resulted',
            ($changes['status'] ?? null) === InvestigationStatus::Cancelled->value => 'cancelled',
            ($changes['status'] ?? null) === InvestigationStatus::InProgress->value => 'started',
            default => 'updated',
        };
    }

    public function auditMasked(): array
    {
        return ['result_summary'];
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
