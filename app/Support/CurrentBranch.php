<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Organization;

/**
 * Which branch the signed-in person is working in right now.
 *
 * Set once per request by the ResolveBranch middleware. Until then (console, seeders, queue jobs) nothing is
 * filtered, so scripts still see the whole hospital. "All branches" (id null) is a read-only-ish overview for people
 * who work in more than one branch; new records made in that mode go to their home branch.
 */
class CurrentBranch
{
    private bool $resolved = false;

    private ?Branch $branch = null;

    private ?Branch $home = null;

    private ?int $organizationId = null;

    public function set(?Branch $branch, Branch $home): void
    {
        $this->resolved = true;
        $this->branch = $branch;
        $this->home = $home;
        $this->organizationId = $home->organization_id;
    }

    public function clear(): void
    {
        $this->resolved = false;
        $this->branch = $this->home = $this->organizationId = null;
    }

    /** True once a request has picked a branch (or "all"); false in scripts. */
    public function resolved(): bool
    {
        return $this->resolved;
    }

    public function isAll(): bool
    {
        return $this->resolved && $this->branch === null;
    }

    /** The branch to filter by, or null for no filter. */
    public function filterId(): ?int
    {
        return $this->branch?->id;
    }

    public function model(): ?Branch
    {
        return $this->branch ?? $this->home;
    }

    /** The customer being served, or null when nothing is filtered (scripts). */
    public function filterOrganizationId(): ?int
    {
        return $this->resolved ? $this->organizationId : null;
    }

    /** The customer a new record belongs to. Scripts with no signed-in person fall back to the first customer. */
    public function organizationWriteId(): ?int
    {
        return $this->organizationId ?? Organization::query()->orderBy('id')->value('id');
    }

    /** The branch a new record belongs to. */
    public function writeId(): ?int
    {
        return $this->branch?->id ?? $this->home?->id ?? Branch::main()?->id;
    }
}
