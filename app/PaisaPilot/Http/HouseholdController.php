<?php

namespace App\PaisaPilot\Http;

use App\PaisaPilot\Services\Households;
use App\PaisaPilot\Support\Credentials;
use App\PaisaPilot\Support\Fields;
use App\PaisaPilot\Support\Input;
use App\PaisaPilot\Support\Limit;
use App\PaisaPilot\Support\PpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Username search, households, members and the household change feed. */
class HouseholdController
{
    public function __construct(private readonly Households $households) {}

    /** Exact email, mobile number or username only; misses and people who turned discovery off look the same. */
    public function search(Request $request): JsonResponse
    {
        $me = (int) $request->attributes->get('pp_user')->id;
        $runsOne = collect($this->households->listFor($me))->contains(fn ($h) => in_array($h['role'], ['owner', 'admin'], true));
        if (! $runsOne) {
            throw new PpException(403, 'forbidden', 'Only household owners and admins can search.');
        }
        Limit::hit("search-hour:$me", 10, 3600);
        Limit::hit("search-day:$me", 30, 86400);
        $user = Credentials::find(Fields::text(Input::body($request, ['username']), 'username', 190, true));
        $user = $user && $user->findable && (int) $user->id !== $me ? $user : null;

        return response()->json(['data' => $user ? ['userRef' => self::ref((int) $user->id, $me), 'username' => $user->username, 'name' => $user->name] : (object) []]);
    }

    /** An opaque, short-lived handle, so invitations cannot be aimed at guessed numeric ids. */
    public static function ref(int $userId, int $for): string
    {
        $body = $userId.'.'.now()->addHour()->getTimestamp();

        return $body.'.'.hash_hmac('sha256', "ref|$for|$body", config('paisapilot.secret') ?: (string) config('app.key'));
    }

    public static function resolveRef(string $ref, int $for): ?int
    {
        [$id, $expires, $signature] = array_pad(explode('.', $ref, 3), 3, '');
        $ok = hash_equals(hash_hmac('sha256', "ref|$for|$id.$expires", config('paisapilot.secret') ?: (string) config('app.key')), $signature);

        return $ok && (int) $expires > now()->getTimestamp() ? (int) $id : null;
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->households->listFor((int) $request->attributes->get('pp_user')->id)]);
    }

    public function store(Request $request): JsonResponse
    {
        $me = (int) $request->attributes->get('pp_user')->id;
        $in = Input::body($request, ['name', 'consentVersion']);
        $name = trim(Fields::text($in, 'name', 60, true));
        self::requireConsent($in->consentVersion ?? null);

        $id = DB::transaction(function () use ($me, $name) {
            DB::table('pp_users')->where('id', $me)->lockForUpdate()->first();
            if ($this->households->activeCount($me) >= Households::MAX_PER_USER) {
                throw new PpException(409, 'household_limit', 'You can be in at most 5 households.');
            }
            $id = (string) Str::uuid();
            DB::table('pp_households')->insert(['id' => $id, 'name' => $name, 'owner_user_id' => $me, 'head_rev' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('pp_household_members')->insert([
                'household_id' => $id, 'user_id' => $me, 'role' => 'admin', 'consent_version' => Households::CONSENT_VERSION,
                'consented_at' => now(), 'joined_at' => now(), 'rev' => 1,
            ]);

            return $id;
        }, 3);

        return response()->json(['data' => $this->households->shape(DB::table('pp_households')->where('id', $id)->first(), $me)], 201);
    }

    public static function requireConsent(mixed $version): void
    {
        if ($version !== Households::CONSENT_VERSION) {
            throw new PpException(403, 'consent_required', 'Read and accept what household members will see.');
        }
    }

    public function update(Request $request, string $h): JsonResponse
    {
        $me = (int) $request->attributes->get('pp_user')->id;
        $in = Input::body($request, ['name', 'ownerUserId']);
        $this->households->write($h, $me, ['owner', 'admin'], function (int $rev, object $household, object $member) use ($in, $h) {
            $set = [];
            if (property_exists($in, 'name')) {
                $set['name'] = trim(Fields::text($in, 'name', 60, true));
            }
            if (property_exists($in, 'ownerUserId')) {
                if ($member->role !== 'owner') {
                    throw new PpException(403, 'forbidden', 'Only the owner can hand over the household.');
                }
                $new = Fields::int($in, 'ownerUserId', 1);
                $target = $this->households->membership($h, $new);
                if (! $target || $target->left_at !== null) {
                    throw new PpException(404, 'not_found', 'Not found.');
                }
                $set['owner_user_id'] = $new;
                DB::table('pp_household_members')->where('household_id', $h)->whereIn('user_id', [$new, (int) $household->owner_user_id])->update(['role' => 'admin', 'rev' => $rev]);
                $this->households->notify($new, 'role_changed', $h, ['role' => 'owner']);
            }
            if ($set) {
                DB::table('pp_households')->where('id', $h)->update($set);
            }

            return [null, $set !== []];
        });

        return response()->json(['data' => $this->households->shape(DB::table('pp_households')->where('id', $h)->first(), $me)]);
    }

    public function destroy(Request $request, string $h): JsonResponse
    {
        $me = (int) $request->attributes->get('pp_user')->id;
        $this->households->write($h, $me, ['owner'], function (int $rev) use ($h, $me) {
            foreach ($this->households->activeMembers($h) as $id) {
                if ($id !== $me) {
                    $this->households->notify($id, 'household_deleted', $h);
                }
            }
            DB::table('pp_households')->where('id', $h)->update(['deleted_at' => now()]);
            // what people shared goes with the household; memberships stay so that they can be told it is gone
            DB::table('pp_shared_expenses')->where('household_id', $h)->delete();
            DB::table('pp_household_budgets')->where('household_id', $h)->delete();
            DB::table('pp_invitations')->where('household_id', $h)->where('status', 'pending')->update(['status' => 'cancelled']);

            return [null, true];
        });

        return response()->json(['data' => (object) []]);
    }

    public function role(Request $request, string $h, int $u): JsonResponse
    {
        $me = (int) $request->attributes->get('pp_user')->id;
        $role = Fields::match(Input::body($request, ['role']), 'role', '/^(admin|member)$/');
        $this->households->write($h, $me, ['owner'], function (int $rev, object $household) use ($h, $u, $role) {
            $target = $this->households->membership($h, $u);
            if (! $target || $target->left_at !== null) {
                throw new PpException(404, 'not_found', 'Not found.');
            }
            if ($u === (int) $household->owner_user_id) {
                throw new PpException(403, 'forbidden', 'The owner’s role cannot be changed.');
            }
            if ($target->role === $role) {
                return [null, false];
            }
            DB::table('pp_household_members')->where('household_id', $h)->where('user_id', $u)->update(['role' => $role, 'rev' => $rev]);
            $this->households->notify($u, 'role_changed', $h, ['role' => $role]);

            return [null, true];
        });

        return response()->json(['data' => $this->member($h, $u)]);
    }

    /** Leave, or remove somebody else. */
    public function removeMember(Request $request, string $h, int $u): JsonResponse
    {
        $me = (int) $request->attributes->get('pp_user')->id;
        $choice = $request->query('expenses', 'keep');
        if (! in_array($choice, ['keep', 'remove'], true)) {
            throw PpException::invalid(['expenses' => ['Use keep or remove.']]);
        }
        $this->households->write($h, $me, [], function (int $rev, object $household, object $member) use ($h, $u, $me, $choice) {
            $leaving = $u === $me;
            $target = $this->households->membership($h, $u);
            if (! $target || $target->left_at !== null) {
                throw new PpException(404, 'not_found', 'Not found.');
            }
            if ($u === (int) $household->owner_user_id) {
                throw new PpException(409, 'owner_of_households', 'Hand the household to someone else, or delete it, first.');
            }
            if (! $leaving && ! ($member->role === 'owner' || ($member->role === 'admin' && $target->role === 'member'))) {
                throw new PpException(403, 'forbidden', 'Your role in this household does not allow that.');
            }
            // removing your own entries on leaving is reversible by sharing again; an admin's removal is permanent
            $status = $choice === 'remove' ? ($leaving ? 'removed' : 'removed_by_admin') : null;
            $this->households->removeMember($h, $u, $status, $rev);
            if ($leaving) {
                $name = DB::table('pp_users')->where('id', $u)->value('name');
                $this->households->notifyAdmins($household, 'member_left', ['name' => $name], $u);
            } else {
                $this->households->notify($u, 'removed_from_household', $h);
            }

            return [null, true];
        });

        return response()->json(['data' => (object) []]);
    }

    private function member(string $h, int $u): array
    {
        return self::memberShape(DB::table('pp_household_members as m')->leftJoin('pp_users as u', 'u.id', '=', 'm.user_id')
            ->where('m.household_id', $h)->where('m.user_id', $u)->first(['m.*', 'u.name', 'u.username']), DB::table('pp_households')->where('id', $h)->first());
    }

    private static function memberShape(object $m, object $household): array
    {
        $time = fn (?string $v) => $v === null ? null : Carbon::parse($v)->utc()->toIso8601ZuluString();

        return [
            'userId' => (int) $m->user_id, 'name' => $m->name ?? 'Former member', 'username' => $m->username ?? '',
            'role' => (int) $household->owner_user_id === (int) $m->user_id ? 'owner' : $m->role,
            'joinedAt' => $time($m->joined_at), 'leftAt' => $time($m->left_at), 'rev' => (int) $m->rev,
        ];
    }

    /** Members, shared expenses and budgets changed after `since`; a page never splits a revision. */
    public function changes(Request $request, string $h): JsonResponse
    {
        $me = (int) $request->attributes->get('pp_user')->id;
        [$household] = $this->households->require($h, $me);
        $since = max(0, (int) $request->query('since', 0));
        $limit = min(max(1, (int) $request->query('limit', 500)), (int) config('paisapilot.limits.page'));
        $head = (int) $household->head_rev;
        if ($since > $head) {
            throw new PpException(409, 'cursor_ahead', 'The server holds older data than this device.', ['headRev' => $head]);
        }

        $tables = ['pp_household_members', 'pp_shared_expenses', 'pp_household_budgets'];
        $revs = [];
        foreach ($tables as $table) {
            $revs = array_merge($revs, DB::table($table)->where('household_id', $h)->where('rev', '>', $since)->where('rev', '<=', $head)->orderBy('rev')->limit($limit + 1)->pluck('rev')->all());
        }
        sort($revs);
        $upTo = count($revs) > $limit ? (int) $revs[$limit - 1] : $head;
        $window = fn (string $table) => DB::table($table)->where('household_id', $h)->where("$table.rev", '>', $since)->where("$table.rev", '<=', $upTo)->orderBy("$table.rev");

        return response()->json(['data' => [
            'household' => $this->households->shape($household, $me),
            'members' => $window('pp_household_members')->leftJoin('pp_users', 'pp_users.id', '=', 'pp_household_members.user_id')
                ->get(['pp_household_members.*', 'pp_users.name', 'pp_users.username'])->map(fn ($m) => self::memberShape($m, $household)),
            'expenses' => $window('pp_shared_expenses')->get()->map(fn ($e) => ExpenseController::expense($e)),
            'budgets' => $window('pp_household_budgets')->get()->map(fn ($b) => ExpenseController::budget($b)),
        ], 'meta' => ['nextSince' => $upTo, 'hasMore' => $upTo < $head, 'headRev' => $head]]);
    }
}
