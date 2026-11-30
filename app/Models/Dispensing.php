<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One confirmed hand-over of medicines against a FINALIZED prescription (a prescription alone never creates one). Rows are never edited or deleted:
 * the record of what left the shelf, from which batch, for whom, by whom, stays as it was. The branch is the one whose stock was used.
 */
class Dispensing extends Model
{
    use BelongsToBranch;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dispensed_on' => 'date:Y-m-d'];
    }

    /** True for the instance returned when the same confirmation was submitted twice (nothing new was done). */
    public bool $replayed = false;

    protected static function booted(): void
    {
        static::updating(function (Dispensing $d) {
            // the only change a dispensing ever accepts: it gets its bill (once)
            if (array_diff(array_keys($d->getDirty()), ['invoice_id', 'updated_at']) !== [] || $d->getOriginal('invoice_id') !== null) {
                throw new \LogicException('A dispensing record cannot be changed.');
            }
        });
        static::deleting(fn () => throw new \LogicException('A dispensing record cannot be deleted.'));
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(PatientPrescription::class, 'prescription_id')->withTrashed();
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispensed_by')->withTrashed();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DispensingLine::class)->orderBy('id');
    }

    public function total(): float
    {
        return (float) $this->lines->sum(fn (DispensingLine $l) => $l->quantity * (float) $l->unit_price);
    }
}
