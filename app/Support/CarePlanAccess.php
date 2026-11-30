<?php

namespace App\Support;

use App\Enums\Specialty;
use App\Models\Organization;
use App\Services\SpecialtyService;

/**
 * Care plans are for clinics that treat more than teeth: a dental-only clinic has its own dental plans and never sees them. A clinic that has not yet
 * confirmed its specialties keeps access (nothing is hidden before review).
 */
class CarePlanAccess
{
    public static function available(): bool
    {
        $service = app(SpecialtyService::class);
        $orgId = $service->currentOrganizationId();
        $org = $orgId ? Organization::query()->find($orgId) : null;
        if ($org === null || $service->stateOf($org) !== 'confirmed') {
            return true;
        }

        return $service->enabledFor($org)->contains(fn (Specialty $s) => $s !== Specialty::Dental);
    }
}
