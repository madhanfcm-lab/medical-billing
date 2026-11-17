<?php

namespace App\Models;

use App\Enums\EnquiryStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone asking about treatment: from the website, a phone call or the front desk. Becomes a patient and an appointment when staff book it. */
class Enquiry extends Model
{
    // The enquiry inbox is shared by the whole clinic: whoever is at the front desk sees every enquiry, whichever branch it was
    // for, with the branch shown on each one. (Patients, bills and so on stay inside their branch.)
    use Auditable, BelongsToOrganization;

    public const SOURCES = ['website' => 'Website', 'phone' => 'Phone call', 'whatsapp' => 'WhatsApp', 'walk_in' => 'Walk-in'];

    protected $guarded = ['id', 'branch_id', 'organization_id'];

    protected function casts(): array
    {
        return [
            'status' => EnquiryStatus::class,
            'preferred_date' => 'date:Y-m-d',
            'contacted_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function contactedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contacted_by');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', [EnquiryStatus::New->value, EnquiryStatus::Contacted->value]);
    }

    public function getSourceLabelAttribute(): string
    {
        return self::SOURCES[$this->source] ?? ucfirst($this->source);
    }

    public function auditLabel(): string
    {
        return $this->name.' · '.$this->phone;
    }

    /** @param  array<string, mixed>  $changes */
    public function auditEvent(array $changes): string
    {
        return match ($changes['status'] ?? null) {
            EnquiryStatus::Contacted->value => 'contacted',
            EnquiryStatus::Booked->value => 'booked',
            EnquiryStatus::Closed->value => 'closed',
            EnquiryStatus::New->value => 'reopened',
            default => 'updated',
        };
    }
}
