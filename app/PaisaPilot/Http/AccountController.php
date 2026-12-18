<?php

namespace App\PaisaPilot\Http;

use App\PaisaPilot\Services\Households;
use App\PaisaPilot\Services\RecordStore;
use App\PaisaPilot\Services\RecoveryCodes;
use App\PaisaPilot\Services\Tokens;
use App\PaisaPilot\Support\Credentials;
use App\PaisaPilot\Support\Input;
use App\PaisaPilot\Support\Limit;
use App\PaisaPilot\Support\PpException;
use App\PaisaPilot\Support\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** The signed-in person's own account, devices and sessions. */
class AccountController
{
    public function __construct(private readonly Tokens $tokens, private readonly RecoveryCodes $codes, private readonly RecordStore $records, private readonly Households $households) {}

    public static function user(object $u): array
    {
        return ['id' => (int) $u->id, 'name' => $u->name, 'username' => $u->username, 'email' => $u->email, 'phone' => $u->phone, 'findable' => (bool) $u->findable];
    }

    public function me(Request $request): JsonResponse
    {
        $u = $request->attributes->get('pp_user');

        return response()->json(['data' => [
            'user' => self::user($u),
            'entitlements' => ['sync', 'household'],
            'households' => $this->households->listFor($u->id),
            'unreadCount' => NotificationController::unread($u->id),
            'codesLeft' => $this->codes->left($u->id),
            'personalData' => [
                'records' => $this->records->count($u->id), 'bytes' => (int) $u->storage_bytes,
                'headRev' => (int) $u->head_rev, 'dataEpoch' => (int) $u->data_epoch,
            ],
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        $u = $request->attributes->get('pp_user');
        $in = Input::body($request, ['name', 'username', 'findable']);
        $set = [];
        if (property_exists($in, 'name')) {
            $set['name'] = Credentials::name($in->name);
        }
        if (property_exists($in, 'username')) {
            $set['username'] = Credentials::username($in->username);
        }
        if (property_exists($in, 'findable')) {
            if (! is_bool($in->findable)) {
                throw PpException::invalid(['findable' => ['Must be true or false.']]);
            }
            $set['findable'] = $in->findable;
        }
        if ($set) {
            try {
                DB::table('pp_users')->where('id', $u->id)->update($set + ['updated_at' => now()]);
            } catch (UniqueConstraintViolationException) {
                throw new PpException(409, 'username_taken', 'That username is already taken.');
            }
        }

        return response()->json(['data' => ['user' => self::user(DB::table('pp_users')->where('id', $u->id)->first())]]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $u = $request->attributes->get('pp_user');
        $this->confirmPassword($request, Input::body($request, ['password'])->password ?? null);
        DB::transaction(function () use ($u) {
            if (DB::table('pp_households')->where('owner_user_id', $u->id)->whereNull('deleted_at')->lockForUpdate()->exists()) {
                throw new PpException(409, 'owner_of_households', 'Hand over or delete the households you own first.');
            }
            $this->households->forget($u->id);
            $this->records->purge($u->id);
            foreach (['pp_tokens', 'pp_devices', 'pp_recovery_codes'] as $table) {
                DB::table($table)->where('user_id', $u->id)->delete();
            }
            DB::table('pp_users')->where('id', $u->id)->delete();
        }, 3);
        $this->records->deleteFiles($u->id);
        SecurityLog::record('account_deleted');

        return response()->json(['data' => (object) []]);
    }

    public function logout(Request $request): JsonResponse
    {
        DB::table('pp_tokens')->where('id', $request->attributes->get('pp_token')->id)->delete();

        return response()->json(['data' => (object) []]);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        return response()->json(['data' => ['revoked' => $this->tokens->revokeAll($request->attributes->get('pp_user')->id)]]);
    }

    public function recoveryCodes(Request $request): JsonResponse
    {
        $this->confirmPassword($request, Input::body($request, ['password'])->password ?? null);

        return response()->json(['data' => ['recoveryCodes' => $this->codes->replace($request->attributes->get('pp_user')->id)]]);
    }

    public function password(Request $request): JsonResponse
    {
        $u = $request->attributes->get('pp_user');
        $in = Input::body($request, ['currentPassword', 'password', 'passwordConfirmation']);
        $this->confirmPassword($request, $in->currentPassword ?? null);
        $new = Credentials::newPassword($in->password ?? null, $in->passwordConfirmation ?? null, $u->username);
        DB::table('pp_users')->where('id', $u->id)->update(['password' => Hash::make($new), 'updated_at' => now()]);
        $this->tokens->revokeAll($u->id, $request->attributes->get('pp_token')->id);

        return response()->json(['data' => (object) []]);
    }

    public function devices(Request $request): JsonResponse
    {
        $token = $request->attributes->get('pp_token');
        $rows = DB::table('pp_devices as d')->join('pp_tokens as t', 't.device_id', '=', 'd.id')
            ->where('d.user_id', $request->attributes->get('pp_user')->id)->where('t.expires_at', '>', now())->whereNull('t.revoked_at')
            ->orderByDesc('d.last_seen_at')->get(['d.id', 'd.name', 'd.platform', 'd.app_version', 'd.last_seen_at']);

        return response()->json(['data' => $rows->map(fn ($d) => [
            'id' => (int) $d->id, 'name' => $d->name, 'platform' => $d->platform, 'appVersion' => $d->app_version,
            'lastSeenAt' => Carbon::parse($d->last_seen_at)->utc()->toIso8601ZuluString(), 'current' => (int) $d->id === (int) $token->device_id,
        ])->values()]);
    }

    public function revokeDevice(Request $request, int $id): JsonResponse
    {
        $device = DB::table('pp_devices')->where('id', $id)->where('user_id', $request->attributes->get('pp_user')->id)->first();
        if (! $device) {
            throw new PpException(404, 'not_found', 'Not found.');
        }
        DB::table('pp_tokens')->where('device_id', $id)->delete();
        DB::table('pp_devices')->where('id', $id)->update(['revoked_at' => now()]);

        return response()->json(['data' => (object) []]);
    }

    private function confirmPassword(Request $request, mixed $password): void
    {
        $u = $request->attributes->get('pp_user');
        Limit::hit("confirm:$u->id", 10, 3600);
        if (! is_string($password) || ! Hash::check($password, $u->password)) {
            throw new PpException(403, 'forbidden', 'That password is not correct.');
        }
    }
}
