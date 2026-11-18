<?php

namespace App\Services;

use App\Contracts\AppliesSpecialtyPresets;
use App\Enums\Specialty;
use App\Models\Organization;

/** Default binding of AppliesSpecialtyPresets: applies nothing. */
class NoSpecialtyPresets implements AppliesSpecialtyPresets
{
    public function apply(Organization $organization, Specialty $specialty): void {}
}
