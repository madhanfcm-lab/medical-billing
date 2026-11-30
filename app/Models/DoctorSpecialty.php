<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One specialty a doctor practises. It belongs to its doctor (and so to the doctor's clinic). */
class DoctorSpecialty extends Model
{
    protected $guarded = ['id'];

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class)->withTrashed();
    }
}
