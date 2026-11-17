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

    protected $fillable = ['department_id', 'user_id', 'name', 'specialization', 'phone', 'consultation_fee', 'is_active', 'qualifications', 'languages', 'bio', 'experience_years', 'photo_path', 'show_on_website', 'website_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'show_on_website' => 'boolean', 'consultation_fee' => 'decimal:2'];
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
