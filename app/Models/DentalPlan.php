<?php

namespace App\Models;

use App\Enums\DentalStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A treatment plan: several procedures, possibly across several visits. Its status is derived from its procedures. */
class DentalPlan extends Model
{
    use Auditable, BelongsToBranch, TracksUser;

    protected $fillable = ['patient_id', 'doctor_id', 'title', 'diagnosis', 'notes', 'start_date', 'target_date'];

    protected function casts(): array
    {
        return ['status' => DentalStatus::class, 'start_date' => 'date:Y-m-d', 'target_date' => 'date:Y-m-d'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(DentalPlanItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function clinicalNotes(): HasMany
    {
        return $this->hasMany(DentalNote::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(DentalAttachment::class);
    }

    public function auditLabel(): string
    {
        return $this->title;
    }

    /** Net total of the procedures that are not cancelled, in paise. */
    public function totalPaise(): int
    {
        return $this->items->reject(fn ($i) => $i->status === DentalStatus::Cancelled)->sum(fn ($i) => $i->netPaise());
    }

    /** @return array{done: int, total: int} procedures completed out of those not cancelled */
    public function progress(): array
    {
        $live = $this->items->reject(fn ($i) => $i->status === DentalStatus::Cancelled);

        return ['done' => $live->where('status', DentalStatus::Completed)->count(), 'total' => $live->count()];
    }
}
