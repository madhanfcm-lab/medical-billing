<?php

namespace App\Support;

use App\Models\Organization;

/** The clinic whose own address (clinicname.yourdomain.com) this request came in on, if any. */
class TenantHost
{
    private ?Organization $organization = null;

    /** The clinic name in the path (yourapp.com/harya) that this request came in under, if any. */
    private ?string $pathSlug = null;

    public function set(?Organization $organization): void
    {
        $this->organization = $organization;
    }

    public function organization(): ?Organization
    {
        return $this->organization;
    }

    public function setPathSlug(?string $slug): void
    {
        $this->pathSlug = $slug;
    }

    public function pathSlug(): ?string
    {
        return $this->pathSlug;
    }
}
