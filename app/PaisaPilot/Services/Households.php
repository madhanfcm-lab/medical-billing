<?php

namespace App\PaisaPilot\Services;

use App\PaisaPilot\Support\PpException;
use Closure;
use Illuminate\Support\Facades\DB;

/** Membership checks, the per-household lock and revision, and notifications. */
class Households
{
    public const MAX_PER_USER = 5;

    public const MAX_MEMBERS = 10;

    public const CONSENT_VERSION = 1;

    /**
     * The household and this person's membership. Outsiders get 404 (never told it exists); former members of a deleted
     * household are told it is gone.
     *
     * @return array{0: object, 1: object} household, membership with role owner|admin|member
     */
    public function require(string $householdId, int $userId, array $roles = []): array
    {
        $household = DB::table('pp_households')->where('id', $householdId)->first();
        $member = $household ? $this->membership($householdId, $userId) : null;
        if (! $member) {
            throw new PpException(404, 'not_found', 'Not found.');
        }
        if ($household->deleted_at !== null) {
            throw new PpException(410, 'household_deleted', 'This household was deleted.');
        }
        if ($member->left_at !== null) {
            throw new PpException(404, 'not_found', 'Not found.');
        }
        if ((int) $household->owner_user_id === $userId) {
            $member->role = 'owner';
        }
        if ($roles && ! in_array($member->role, $roles, true)) {
            throw new PpException(403, 'forbidden', 'Your role in this household does not allow that.');
        }

        return [$household, $member];
    }

    public function membership(string $householdId, int $userId): ?object
    {
        return DB::table('pp_household_members')->where('household_id', $householdId)->where('user_id', $userId)->first();
    }

    /**
     * Run a change under the household's lock. The role is checked again inside, so a demotion or removal that happened a
     * moment ago counts. The callback gets the revision to write with; the head moves only if it says it changed something.
     *
     * @template T
     *
     * @param  Closure(int $rev, object $household, object $member): array{0: T, 1: bool}  $work
     * @return T
     */
    public function write(string $householdId, int $userId, array $roles, Closure $work): mixed
    {
        return DB::transaction(function () use ($householdId, $userId, $roles, $work) {
            DB::table('pp_households')->where('id', $householdId)->lockForUpdate()->first();
            [$household, $member] = $this->require($householdId, $userId, $roles);
            $rev = (int) $household->head_rev + 1;
            [$result, $changed] = $work($rev, $household, $member);
            if ($changed) {
                DB::table('pp_households')->where('id', $householdId)->update(['head_rev' => $rev, 'updated_at' => now()]);
            }

            return $result;
        }, 3);
    }

    /** @return list<int> */
    public function activeMembers(string $householdId): array
    {
        return DB::table('pp_household_members')->where('household_id', $householdId)->whereNull('left_at')->pluck('user_id')->map(fn ($v) => (int) $v)->all();
    }

    public function activeCount(int $userId): int
    {
        return DB::table('pp_household_members as m')->join('pp_households as h', 'h.id', '=', 'm.household_id')
            ->where('m.user_id', $userId)->whereNull('m.left_at')->whereNull('h.deleted_at')->count();
    }

    /** The contract's Household shape. */
    public function shape(object $household, int $userId): array
    {
        $role = (int) $household->owner_user_id === $userId ? 'owner' : $this->membership($household->id, $userId)?->role;

        return [
            'id' => $household->id, 'name' => $household->name, 'ownerUserId' => (int) $household->owner_user_id, 'role' => $role,
            'memberCount' => count($this->activeMembers($household->id)), 'headRev' => (int) $household->head_rev,
        ];
    }

    /** @return list<array> */
    public function listFor(int $userId): array
    {
        return DB::table('pp_household_members as m')->join('pp_households as h', 'h.id', '=', 'm.household_id')
            ->where('m.user_id', $userId)->whereNull('m.left_at')->whereNull('h.deleted_at')->orderBy('h.created_at')->orderBy('h.id')
            ->get(['h.*'])->map(fn ($h) => $this->shape($h, $userId))->all();
    }

    public function notify(int $userId, string $type, string $householdId, array $data = []): void
    {
        $name = DB::table('pp_households')->where('id', $householdId)->value('name');
        DB::table('pp_notifications')->insert([
            'user_id' => $userId, 'type' => $type, 'household_id' => $householdId,
            'data' => RecordStore::json(['householdName' => $name] + $data), 'created_at' => now(),
        ]);
    }

    /** Owners and admins, optionally without one person. */
    public function notifyAdmins(object $household, string $type, array $data, int $except): void
    {
        $ids = DB::table('pp_household_members')->where('household_id', $household->id)->whereNull('left_at')->where('role', 'admin')->pluck('user_id')->all();
        foreach (array_unique([(int) $household->owner_user_id, ...array_map('intval', $ids)]) as $id) {
            if ($id !== $except) {
                $this->notify($id, $type, $household->id, $data);
            }
        }
    }

    /** End a membership and settle what the person had shared. Call inside write(). */
    public function removeMember(string $householdId, int $userId, ?string $expenseStatus, int $rev): void
    {
        DB::table('pp_household_members')->where('household_id', $householdId)->where('user_id', $userId)->update(['left_at' => now(), 'role' => 'member', 'rev' => $rev]);
        if ($expenseStatus) {
            DB::table('pp_shared_expenses')->where('household_id', $householdId)->where('payer_user_id', $userId)->where('status', '!=', 'removed_by_admin')
                ->update(['status' => $expenseStatus, 'rev' => $rev, 'updated_at' => now()->format('Y-m-d H:i:s.v')]);
        }
    }

    /**
     * Account deletion: remove the person's memberships and blank what they shared. Rows stay as empty tombstones so that
     * other phones learn of the removal.
     */
    public function forget(int $userId): void
    {
        $ids = DB::table('pp_household_members')->where('user_id', $userId)->pluck('household_id');
        foreach ($ids as $householdId) {
            $household = DB::table('pp_households')->where('id', $householdId)->lockForUpdate()->first();
            if (! $household || $household->deleted_at !== null) {
                continue;
            }
            $rev = (int) $household->head_rev + 1;
            $this->removeMember($householdId, $userId, null, $rev);
            DB::table('pp_shared_expenses')->where('household_id', $householdId)->where('payer_user_id', $userId)->update([
                'status' => 'removed', 'amount' => 0, 'title' => '', 'note' => '', 'category_key' => '', 'category_name' => '',
                'rev' => $rev, 'updated_at' => now()->format('Y-m-d H:i:s.v'),
            ]);
            DB::table('pp_households')->where('id', $householdId)->update(['head_rev' => $rev]);
        }
        DB::table('pp_invitations')->where('invitee_id', $userId)->orWhere('inviter_id', $userId)->delete();
        DB::table('pp_notifications')->where('user_id', $userId)->delete();
    }
}
