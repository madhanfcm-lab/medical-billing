<?php

namespace App\Policies;

use App\Models\InventoryPurchase;
use App\Models\InventoryPurchaseReturn;
use App\Models\User;

class InventoryPurchaseReturnPolicy
{
    /** A return is visible to people who can see stock and work in the branch it was made in. */
    public function view(User $user, InventoryPurchaseReturn $return): bool
    {
        return $user->can('inventory.view') && $this->inBranch($user, $return->organization_id, $return->branch_id);
    }

    /** Returning goods needs the same permission as entering a purchase, and a branch the person may work in. */
    public function create(User $user, InventoryPurchase $purchase): bool
    {
        return $user->can('inventory.manage') && $this->inBranch($user, $purchase->organization_id, $purchase->branch_id);
    }

    private function inBranch(User $user, ?int $organizationId, int $branchId): bool
    {
        return $user->organization_id === $organizationId && $user->accessibleBranches()->pluck('id')->contains($branchId);
    }
}
