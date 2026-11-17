<?php

namespace App\Policies;

use App\Models\InventoryTransfer;
use App\Models\User;

class InventoryTransferPolicy
{
    /** A transfer is visible to people who can work in the branch it left or the branch it went to. */
    public function view(User $user, InventoryTransfer $transfer): bool
    {
        if (! $user->can('inventory.view') || $user->organization_id !== $transfer->organization_id) {
            return false;
        }
        $mine = $user->accessibleBranches()->pluck('id');

        return $mine->contains($transfer->from_branch_id) || $mine->contains($transfer->to_branch_id);
    }
}
