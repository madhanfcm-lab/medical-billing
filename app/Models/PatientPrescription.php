<?php

namespace App\Models;

use App\Models\Builders\PrescriptionBuilder;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * A prescription: a header plus its medicine lines. It is not auditable through the model events because the lines change
 * together with the header; PatientRecordService writes one audit entry per change that includes the lines.
 */
class PatientPrescription extends Model
{
    use BelongsToBranch, SoftDeletes, TracksUser;

    public const DRAFT = 'draft';

    public const FINAL = 'final';

    public const SUPERSEDED = 'superseded';

    protected $fillable = ['visit_id', 'doctor_id', 'prescribed_on', 'diagnosis', 'advice'];

    protected function casts(): array
    {
        return ['prescribed_on' => 'date:Y-m-d', 'finalized_at' => 'datetime', 'superseded_at' => 'datetime', 'version' => 'integer'];
    }

    /** Set by the model's own updating event for the very next query of a save(); see PrescriptionBuilder::update(). */
    private static bool $modelWrite = false;

    public static function consumeModelWrite(): bool
    {
        $was = self::$modelWrite;
        self::$modelWrite = false;

        return $was;
    }

    public function newEloquentBuilder($query): PrescriptionBuilder
    {
        return new PrescriptionBuilder($query);
    }

    protected static function booted(): void
    {
        // A finalized prescription is immutable. The only change it ever accepts is being marked superseded when its correction is finalized.
        static::updating(function (PatientPrescription $rx) {
            $was = $rx->getOriginal('status');
            if ($was !== self::DRAFT && $was !== null) {
                $changed = array_keys($rx->getDirty());
                $housekeeping = ['updated_at', 'updated_by'];
                $transition = $was === self::FINAL && $rx->status === self::SUPERSEDED && array_diff($changed, array_merge(['status', 'superseded_at'], $housekeeping)) === [];
                if (! $transition) {
                    throw new LogicException('A final prescription cannot be changed. Start a correction instead.');
                }
            }
            self::$modelWrite = true;   // this save passed every check: its query may write the lifecycle columns
        });
        static::updated(fn () => self::$modelWrite = false);
        static::deleting(function (PatientPrescription $rx) {
            if (! $rx->isDraft() && ! $rx->isForceDeleting()) {
                throw new LogicException('A final prescription cannot be deleted.');
            }
        });
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function isFinal(): bool
    {
        return $this->status === self::FINAL;
    }

    public function isSuperseded(): bool
    {
        return $this->status === self::SUPERSEDED;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::DRAFT => __('Draft'), self::SUPERSEDED => __('Superseded'), default => __('Final'),
        };
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id')->withTrashed();
    }

    /** What the pharmacy actually handed over against this prescription (never created by prescribing). */
    public function dispensings(): HasMany
    {
        return $this->hasMany(Dispensing::class, 'prescription_id');
    }

    /** The prescription that replaced this one (a finalized correction), if any. */
    public function replacedBy(): HasMany
    {
        return $this->hasMany(self::class, 'supersedes_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PatientPrescriptionItem::class)->orderBy('position');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed();
    }

    public function belongToPatient(Patient $patient): static
    {
        $this->patient_id = $patient->id;
        $this->branch_id = $patient->branch_id;
        $this->organization_id = $patient->organization_id;

        return $this;
    }

    public function auditLabel(): string
    {
        return 'prescription of '.format_date($this->prescribed_on);
    }

    /** The lines as plain arrays (for the audit trail and the edit form). */
    public function itemsSnapshot(): array
    {
        return $this->items->map(fn ($i) => array_filter($i->only(PatientPrescriptionItem::SNAPSHOT), fn ($v) => $v !== null && $v !== ''))->all();
    }
}
