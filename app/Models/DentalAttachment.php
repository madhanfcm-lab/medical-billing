<?php

namespace App\Models;

use App\Enums\DentalAttachmentKind;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** An X-ray, photo, consent or document. The file is on the private disk and is only reachable through the authorized download route. */
class DentalAttachment extends Model
{
    use Auditable, BelongsToBranch, SoftDeletes, TracksUser;

    protected $fillable = ['patient_id', 'dental_plan_id', 'dental_plan_item_id', 'kind', 'title', 'tooth', 'taken_on', 'signed_by', 'notes'];

    /** The storage path is never mass-assignable and never leaves the server. */
    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['kind' => DentalAttachmentKind::class, 'taken_on' => 'date:Y-m-d', 'size' => 'integer'];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(DentalPlan::class, 'dental_plan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function hasFile(): bool
    {
        return $this->path !== null;
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    public function auditLabel(): string
    {
        return $this->kind->label().': '.$this->title;
    }
}
