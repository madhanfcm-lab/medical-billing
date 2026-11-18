<?php

namespace App\Contracts;

use App\Enums\Specialty;
use App\Models\Organization;

/**
 * Seeds a clinic with the starting content of a specialty (departments, services, categories, templates).
 * Called when a clinic is created with a specialty and by "Set up this clinic". The default binding does nothing;
 * App\Services\SpecialtyPresetApplier (wave B) replaces it.
 */
interface AppliesSpecialtyPresets
{
    public function apply(Organization $organization, Specialty $specialty): void;
}
