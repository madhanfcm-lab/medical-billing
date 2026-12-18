<?php

namespace App\PaisaPilot\Http;

use App\PaisaPilot\Services\Households;
use App\PaisaPilot\Support\Fields;
use App\PaisaPilot\Support\Input;
use App\PaisaPilot\Support\Limit;
use App\PaisaPilot\Support\PpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** In-app invitations: created by owners and admins, answered only by the person invited. */
class InvitationController
{
    public function __construct(private readonly Households $households) {}

    public function store(Request $request, string $h): JsonResponse
    {
        $me = (int) $request->attributes->get('pp_user')->id;
        $in = Input::body($request, ['userRef', 'role']);
        $role = Fields::match($in, 'role', '/^(admin|member)$/');
        $invitee = HouseholdController::resolveRef(Fields::text($in, 'userRef', 200, true), $me);

        $id = $this->households->write($h, $me, ['owner', 'admin'], function (int $rev, object $household, object $member) use ($h, $me, $role, $invitee) {
            if ($role === 'admin' && $member->role !== 'owner') {
                throw new PpException(403, 'forbidden', 'Only the owner can invite an admin.');
            }
            if ($invitee === null || ! DB::table('pp_users')->where('id', $invitee)->exists()) {
                throw new PpException(404, 'not_found', 'Search for the person again.');
            }
            $target = $this->households->membership($h, $invitee);
            if ($target && $target->left_at === null) {
                throw new PpException(409, 'already_member', 'That person is already a member.');
            }
            $sent = DB::table('pp_invitations')->where('household_id', $h)->where('invitee_id', $invitee);
            if ((clone $sent)->where('status', 'pending')->where('expires_at', '>', now())->exists()) {
                throw new PpException(409, 'already_invited', 'That person already has an invitation.');
            }
            if ((clone $sent)->where('status', 'declined')->where('responded_at', '>', now()->subDays(30))->count() >= 2) {
                throw new PpException(429, 'rate_limited', 'That person declined twice. Try again in a month.');
            }
            if (count($this->households->activeMembers($h)) >= Households::MAX_MEMBERS) {
                throw new PpException(409, 'household_full', 'A household can have at most 10 members.');
            }
            Limit::hit("invite:$h", 20, 86400);
            $id = (string) Str::uuid();
            DB::table('pp_invitations')->insert([
                'id' => $id, 'household_id' => $h, 'inviter_id' => $me, 'invitee_id' => $invitee, 'role' => $role,
                'status' => 'pending', 'created_at' => now(), 'expires_at' => now()->addDays(7),
            ]);
            $this->households->notify($invitee, 'invitation_received', $h, ['invitationId' => $id]);

            return [$id, false];
        });

        return response()->json(['data' => $this->list(fn ($q) => $q->where('i.id', $id))[0]], 201);
    }

    public function index(Request $request, string $h): JsonResponse
    {
        $this->households->require($h, (int) $request->attributes->get('pp_user')->id, ['owner', 'admin']);

        return response()->json(['data' => $this->list(fn ($q) => $q->where('i.household_id', $h)->where('i.status', 'pending')->where('i.expires_at', '>', now()))]);
    }

    public function cancel(Request $request, string $h, string $id): JsonResponse
    {
        $this->households->require($h, (int) $request->attributes->get('pp_user')->id, ['owner', 'admin']);
        $done = DB::table('pp_invitations')->where('id', $id)->where('household_id', $h)->where('status', 'pending')->update(['status' => 'cancelled', 'responded_at' => now()]);
        if (! $done) {
            throw new PpException(404, 'not_found', 'Not found.');
        }

        return response()->json(['data' => (object) []]);
    }

    public function received(Request $request): JsonResponse
    {
        $me = (int) $request->attributes->get('pp_user')->id;

        return response()->json(['data' => $this->list(fn ($q) => $q->where('i.invitee_id', $me)->where('i.status', 'pending')->where('i.expires_at', '>', now())->whereNull('h.deleted_at'))]);
    }

    public function accept(Request $request, string $id): JsonResponse
    {
        $me = (int) $request->attributes->get('pp_user')->id;
        HouseholdController::requireConsent(Input::body($request, ['consentVersion'])->consentVersion ?? null);
        $householdId = $this->mine($id, $me)->household_id;

        DB::transaction(function () use ($id, $me, $householdId) {
            DB::table('pp_users')->where('id', $me)->lockForUpdate()->first();
            $household = DB::table('pp_households')->where('id', $householdId)->lockForUpdate()->first();
            $invitation = $this->pending($id, $me);
            if (! $household || $household->deleted_at !== null) {
                throw new PpException(410, 'household_deleted', 'This household was deleted.');
            }
            if ($this->households->activeCount($me) >= Households::MAX_PER_USER) {
                throw new PpException(409, 'household_limit', 'You can be in at most 5 households.');
            }
            if (count($this->households->activeMembers($householdId)) >= Households::MAX_MEMBERS) {
                throw new PpException(409, 'household_full', 'This household is full.');
            }
            $rev = (int) $household->head_rev + 1;
            DB::table('pp_household_members')->updateOrInsert(
                ['household_id' => $householdId, 'user_id' => $me],
                ['role' => $invitation->role, 'consent_version' => Households::CONSENT_VERSION, 'consented_at' => now(), 'joined_at' => now(), 'left_at' => null, 'rev' => $rev],
            );
            DB::table('pp_households')->where('id', $householdId)->update(['head_rev' => $rev]);
            DB::table('pp_invitations')->where('id', $id)->update(['status' => 'accepted', 'responded_at' => now()]);
            $this->households->notify((int) $invitation->inviter_id, 'invitation_accepted', $householdId, ['name' => DB::table('pp_users')->where('id', $me)->value('name')]);
        }, 3);

        return response()->json(['data' => $this->households->shape(DB::table('pp_households')->where('id', $householdId)->first(), $me)]);
    }

    public function decline(Request $request, string $id): JsonResponse
    {
        $me = (int) $request->attributes->get('pp_user')->id;
        $invitation = $this->pending($id, $me);
        DB::table('pp_invitations')->where('id', $id)->update(['status' => 'declined', 'responded_at' => now()]);
        $this->households->notify((int) $invitation->inviter_id, 'invitation_declined', $invitation->household_id, ['name' => $request->attributes->get('pp_user')->name]);

        return response()->json(['data' => (object) []]);
    }

    /** Only the invitee can even learn that it exists. */
    private function mine(string $id, int $me): object
    {
        $invitation = DB::table('pp_invitations')->where('id', $id)->where('invitee_id', $me)->first();
        if (! $invitation) {
            throw new PpException(404, 'not_found', 'Not found.');
        }

        return $invitation;
    }

    private function pending(string $id, int $me): object
    {
        $invitation = $this->mine($id, $me);
        if ($invitation->status !== 'pending' || now()->greaterThanOrEqualTo($invitation->expires_at)) {
            throw new PpException(410, 'invitation_expired', 'This invitation is no longer open.');
        }

        return $invitation;
    }

    private function list(\Closure $filter): array
    {
        $query = DB::table('pp_invitations as i')->join('pp_households as h', 'h.id', '=', 'i.household_id')
            ->join('pp_users as inviter', 'inviter.id', '=', 'i.inviter_id')->join('pp_users as invitee', 'invitee.id', '=', 'i.invitee_id');
        $filter($query);

        return $query->orderBy('i.created_at')->get(['i.*', 'h.name as household_name', 'inviter.name as inviter_name', 'invitee.username as invitee_username', 'invitee.name as invitee_name'])
            ->map(fn ($r) => [
                'id' => $r->id, 'householdId' => $r->household_id, 'householdName' => $r->household_name, 'inviterName' => $r->inviter_name,
                'inviteeUsername' => $r->invitee_username, 'inviteeName' => $r->invitee_name, 'role' => $r->role, 'status' => $r->status,
                'expiresAt' => Carbon::parse($r->expires_at)->utc()->toIso8601ZuluString(),
            ])->all();
    }
}
