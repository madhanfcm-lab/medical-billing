<?php

namespace App\Support;

use App\Models\Branch;
use Illuminate\Support\Collection;

/**
 * Which branches the stock screens and reports may look at right now: the branch being worked in, or (in "All branches" mode)
 * every branch the signed-in person is allowed to use. The branch global scope alone would let "All branches" show the
 * whole organization, so stock queries add this on top.
 */
final class InventoryScope
{
    /** @return Collection<int, Branch> */
    public static function branches(): Collection
    {
        $current = app(CurrentBranch::class);
        $user = auth()->user();

        if ($current->filterId() !== null) {
            return Branch::query()->whereKey($current->filterId())->get();
        }
        if ($user !== null && ! $user->is_super_admin && $user->organization_id !== null) {
            return $user->accessibleBranches();
        }

        return Branch::query()->active()->orderBy('name')->get();
    }

    /** @return list<int> */
    public static function branchIds(): array
    {
        return self::branches()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** True when a branch id is one this person may read or move stock in. */
    public static function allows(int $branchId): bool
    {
        return in_array($branchId, self::branchIds(), true);
    }
}
