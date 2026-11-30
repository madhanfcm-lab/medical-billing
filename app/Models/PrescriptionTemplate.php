<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A doctor's saved set of medicines to start a prescription from. Private to its owner unless shared with the clinic. Holds no patient data. */
class PrescriptionTemplate extends Model
{
    use Auditable, BelongsToOrganization, TracksUser;

    protected $fillable = ['name', 'shared', 'diagnosis', 'advice', 'items'];

    protected function casts(): array
    {
        return ['shared' => 'boolean', 'items' => 'array'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /** Mine, or shared by a colleague of this clinic. */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        return $q->where(fn ($w) => $w->where('user_id', $user->id)->orWhere('shared', true));
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
