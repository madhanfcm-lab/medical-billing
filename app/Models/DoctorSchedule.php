<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One working weekday of a doctor at one branch. See DoctorAvailabilityService for how it is applied. */
class DoctorSchedule extends Model
{
    use BelongsToOrganization;

    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /** How long one slot is, as offered on the schedule screen. */
    public const SLOT_MINUTES = [5, 10, 15, 20, 30, 45, 60];

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['weekday' => 'integer', 'slot_minutes' => 'integer'];
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** "HH:MM" of a stored time ("09:00:00"). */
    public static function hm(?string $time): ?string
    {
        return $time === null || $time === '' ? null : substr($time, 0, 5);
    }
}
