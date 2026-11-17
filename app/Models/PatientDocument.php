<?php

namespace App\Models;

use App\Enums\DocumentCategory;
use App\Models\Concerns\IsPatientRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A scanned report, X-ray, referral or consent form. The file sits on a private disk and is only served through an authorized route. */
class PatientDocument extends Model
{
    use IsPatientRecord, SoftDeletes;

    protected $fillable = ['visit_id', 'category', 'title', 'document_date', 'notes'];

    /** Where the file lives on disk is never sent to a browser. */
    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['category' => DocumentCategory::class, 'document_date' => 'date:Y-m-d', 'size' => 'integer'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function getSizeLabelAttribute(): string
    {
        return $this->size >= 1048576 ? round($this->size / 1048576, 1).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function auditLabel(): string
    {
        return $this->title.' ('.$this->original_name.')';
    }
}
