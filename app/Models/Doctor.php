<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Doctor extends Model
{
    use BelongsToOrganization, HasFactory, SoftDeletes, TracksUser;

    protected $fillable = ['department_id', 'user_id', 'name', 'specialization', 'phone', 'consultation_fee', 'is_active', 'qualifications'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'consultation_fee' => 'decimal:2'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Login account of this doctor (so a Doctor user only sees their own patients). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function specialtyLinks(): HasMany
    {
        return $this->hasMany(DoctorSpecialty::class);
    }

    /** The specialties this doctor practises (keys such as "eye_care"); empty when the clinic never said. @return list<string> */
    public function specialtyKeys(): array
    {
        return $this->specialtyLinks()->pluck('specialty')->all();
    }

    /** Replace the doctor's specialties with exactly these. @param  list<string>  $keys */
    public function syncSpecialties(array $keys): void
    {
        $keys = array_values(array_unique($keys));
        $this->specialtyLinks()->whereNotIn('specialty', $keys)->delete();
        foreach ($keys as $key) {
            $this->specialtyLinks()->firstOrCreate(['specialty' => $key]);
        }
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(DoctorSchedule::class);
    }

    public function timeOffs(): HasMany
    {
        return $this->hasMany(DoctorTimeOff::class);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
