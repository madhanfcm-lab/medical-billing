<?php

namespace App\Models;

use App\Enums\BloodGroup;
use App\Enums\Gender;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    use Auditable, BelongsToBranch, HasFactory, SoftDeletes, TracksUser;

    protected $fillable = [
        'name', 'gender', 'date_of_birth', 'phone', 'alternate_phone', 'email', 'address',
        'blood_group', 'allergies', 'emergency_contact_name', 'emergency_contact_phone', 'state_code',
    ];

    public function auditLabel(): string
    {
        return trim(($this->uhid ? $this->uhid.' ' : '').$this->name);
    }

    /** Health details are recorded by field name only. */
    public function auditMasked(): array
    {
        return ['allergies', 'allergy_status', 'blood_group'];
    }

    /** True only while PatientRecordService is saving an allergy review: any other change to the allergy text leaves it unreviewed. */
    public bool $reviewingAllergies = false;

    protected static function booted(): void
    {
        static::saving(function (Patient $p) {
            // Only an existing row that already carries the review columns: a new patient has nothing to reset, and code that runs just before
            // the migration (columns not there yet) must keep saving patients.
            if ($p->exists && $p->isDirty('allergies') && ! $p->reviewingAllergies && array_key_exists('allergies_verified_at', $p->getAttributes())) {
                $p->allergies_verified_at = null;   // changed outside a review: it has not been confirmed with the patient
                if (filled($p->allergies)) {
                    $p->allergy_status = null;      // text and "none known" can never both be true
                }
            }
        });
    }

    /**
     * What the record really says about allergies. A patient with nothing recorded is "unknown": never "no allergies".
     *
     * @return 'recorded'|'none_known'|'unknown'
     */
    public function allergyState(): string
    {
        if (filled(trim((string) $this->allergies))) {
            return 'recorded';
        }

        return $this->allergy_status === 'none_known' ? 'none_known' : 'unknown';
    }

    /** "Mohan Deshmukh, 68 yrs": the age part is simply left out when the date of birth is not known. */
    public function ageText(): ?string
    {
        return $this->date_of_birth ? $this->age_label : null;
    }

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date:Y-m-d',
            'gender' => Gender::class,
            'blood_group' => BloodGroup::class,
            'allergies_verified_at' => 'datetime',
        ];
    }

    public function portalAccount(): HasOne
    {
        return $this->hasOne(PatientAccount::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    public function emiPlans(): HasMany
    {
        return $this->hasMany(EmiPlan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Doctors only see patients they have treated (a visit under their own Doctor profile).
     * Everyone else sees all patients.
     */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if (! $user->hasRole('doctor')) {
            return $q;
        }

        return $q->whereIn('patients.id', Visit::query()->where('doctor_id', $user->doctorProfile?->id ?? 0)->select('patient_id'));
    }

    /** "34 yrs", "8 mths" or "12 days"; "—" when DOB is unknown. */
    public function getAgeLabelAttribute(): string
    {
        if (! $this->date_of_birth) {
            return '—';
        }
        $dob = $this->date_of_birth;
        $years = $dob->diffInYears(now(), true);
        if ($years >= 1) {
            return (int) $years.' yrs';
        }
        $months = (int) $dob->diffInMonths(now(), true);

        return $months >= 1 ? $months.' mths' : (int) $dob->diffInDays(now(), true).' days';
    }

    /** Name, phone or UHID contains $term. */
    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        }
        $like = '%'.addcslashes($term, '%_\\').'%';

        return $q->where(fn ($w) => $w->where('name', 'like', $like)
            ->orWhere('phone', 'like', $like)
            ->orWhere('uhid', 'like', $like));
    }
}
