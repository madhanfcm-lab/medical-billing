<?php

namespace App\Support;

use App\Models\Organization;

/** The clinic whose own address (clinicname.yourdomain.com) this request came in on, if any. */
class TenantHost
{
    private ?Organization $organization = null;

    public function set(?Organization $organization): void
    {
        $this->organization = $organization;
    }

    public function organization(): ?Organization
    {
        return $this->organization;
    }
}
