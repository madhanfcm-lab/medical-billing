<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Support\CurrentBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Keeps a record inside one customer (organization): while a signed-in request is running, every query is limited to
 * its organization and new records are stamped with it. This is what stops one clinic from ever seeing another's data.
 * Scripts (console, seeders) are not filtered.
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', function (Builder $query) {
            $org = app(CurrentBranch::class)->filterOrganizationId();
            if ($org !== null) {
                $query->where($query->getModel()->getTable().'.organization_id', $org);
            }
        });

        static::creating(function ($model) {
            if (method_exists($model, 'belongsToNoOrganization') && $model->belongsToNoOrganization()) {
                return;
            }
            $model->organization_id ??= app(CurrentBranch::class)->organizationWriteId();
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
