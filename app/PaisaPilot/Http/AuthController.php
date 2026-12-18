<?php

namespace App\PaisaPilot\Http;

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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** The doors without a token: configuration, open self-registration, sign-in and account recovery. */
class AuthController
{
    /** A real bcrypt hash, checked for unknown usernames so both failures take the same time. */
    private const DECOY = '$2y$12$F4Zvcu3j3PsFtxV5UN6FzeeZh2NjiQ/TQj.flbAE4vb4cEj3u6eIu';

    public function __construct(private readonly Tokens $tokens, private readonly RecoveryCodes $codes) {}

    public function config(): JsonResponse
    {
        return response()->json(['data' => [
            'contractVersion' => '1.1.0',
            'minAppVersion' => config('paisapilot.min_app_version'),
            'registrationOpen' => (bool) config('paisapilot.registration'),
            'limits' => config('paisapilot.limits'),
        ]]);
    }

    public function notFound(): never
    {
        throw new PpException(404, 'not_found', 'Not found.');
    }

    public function register(Request $request): JsonResponse
    {
        $ip = $request->ip();
        $rate = config('paisapilot.rate');
        Limit::hit("register-try:$ip", $rate['register_attempts_per_hour'], 3600);
        if (! config('paisapilot.registration') || DB::table('pp_users')->count() >= config('paisapilot.max_users')) {
            throw new PpException(403, 'registration_closed', 'New accounts cannot be created right now.');
        }
        Limit::check("register-hour:$ip", $rate['register_per_hour']);
        Limit::check("register-day:$ip", $rate['register_per_day']);

        $in = Input::body($request, ['name', 'username', 'email', 'phone', 'password', 'passwordConfirmation', 'device']);
        $name = Credentials::name($in->name ?? null);
        // app 1.1 sends only a username; newer ones send email and phone, and the username is made for them
        $byName = property_exists($in, 'username') && ! property_exists($in, 'email') && ! property_exists($in, 'phone');
        $email = $byName ? null : Credentials::email($in->email ?? null);
        $phone = $byName ? null : Credentials::phone($in->phone ?? null);
        $username = $byName || property_exists($in, 'username') ? Credentials::username($in->username ?? null) : 'u_'.bin2hex(random_bytes(8));
        $password = Credentials::newPassword($in->password ?? null, $in->passwordConfirmation ?? null, $email ?? $username);
        $device = Credentials::device($in->device ?? null);

        try {
            $id = DB::table('pp_users')->insertGetId([
                'name' => $name, 'username' => $username, 'email' => $email, 'phone' => $phone, 'password' => Hash::make($password),
                'created_at' => now(), 'updated_at' => now(), 'last_login_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            if ($email && DB::table('pp_users')->where('email', $email)->exists()) {
                throw new PpException(409, 'email_taken', 'An account with this email already exists. Sign in instead.');
            }
            if ($phone && DB::table('pp_users')->where('phone', $phone)->exists()) {
                throw new PpException(409, 'phone_taken', 'An account with this mobile number already exists. Sign in instead.');
            }
            throw new PpException(409, 'username_taken', 'That username is already taken.');
        }
        Limit::hit("register-hour:$ip", $rate['register_per_hour'], 3600);
        Limit::hit("register-day:$ip", $rate['register_per_day'], 86400);

        SecurityLog::record('register', $id);

        return $this->session($id, $device, ['recoveryCodes' => $this->codes->replace($id)]);
    }

    public function login(Request $request): JsonResponse
    {
        $in = Input::body($request, ['username', 'password', 'device']);
        $identifier = strtolower(trim(is_string($in->username ?? null) ? $in->username : ''));
        $password = is_string($in->password ?? null) ? $in->password : '';
        $rate = config('paisapilot.rate');
        Limit::hit('login-ip:'.$request->ip(), $rate['login_ip_per_minute'], 60);
        $user = Credentials::find($identifier);
        // one allowance per account, however it is named
        $key = $user->username ?? $identifier;
        Limit::hit("login:$key|".$request->ip(), $rate['login_per_minute'], 60);
        Limit::check("login-user:$key", $rate['login_user_per_hour']);
        $device = Credentials::device($in->device ?? null);

        if (! Hash::check($password, $user->password ?? self::DECOY) || ! $user) {
            Limit::hit("login-user:$key", $rate['login_user_per_hour'], 3600);
            SecurityLog::record('login_failed', $user->id ?? null);
            throw new PpException(401, 'invalid_credentials', 'Wrong email, mobile number or password.');
        }
        DB::table('pp_users')->where('id', $user->id)->update(['last_login_at' => now()]);

        return $this->session($user->id, $device);
    }

    public function recover(Request $request): JsonResponse
    {
        $in = Input::body($request, ['username', 'recoveryCode', 'password', 'passwordConfirmation', 'device']);
        $identifier = strtolower(trim(is_string($in->username ?? null) ? $in->username : ''));
        $rate = config('paisapilot.rate');
        Limit::hit('recover-ip:'.$request->ip(), $rate['recover_ip_per_hour'], 3600);
        $user = Credentials::find($identifier);
        Limit::hit('recover:'.($user->username ?? $identifier).'|'.$request->ip(), $rate['recover_per_hour'], 3600);
        $password = Credentials::newPassword($in->password ?? null, $in->passwordConfirmation ?? null, $identifier);
        $device = Credentials::device($in->device ?? null);
        $code = is_string($in->recoveryCode ?? null) ? $in->recoveryCode : '';

        $done = $user && DB::transaction(function () use ($user, $code, $password) {
            if (! $this->codes->consume($user->id, $code)) {
                return false;
            }
            DB::table('pp_users')->where('id', $user->id)->update(['password' => Hash::make($password), 'updated_at' => now()]);
            $this->tokens->revokeAll($user->id);

            return true;
        }, 3);
        if (! $done) {
            SecurityLog::record('recover_failed', $user->id ?? null);
            throw new PpException(401, 'invalid_recovery', 'That email or mobile number and recovery code do not match.');
        }

        SecurityLog::record('recovered', $user->id);

        return $this->session($user->id, $device, ['codesLeft' => $this->codes->left($user->id)]);
    }

    private function session(int $userId, object $device, array $extra = []): JsonResponse
    {
        $user = DB::table('pp_users')->where('id', $userId)->first();

        return response()->json(['data' => $this->tokens->issue($userId, $device) + [
            'user' => AccountController::user($user),
            'entitlements' => ['sync', 'household'],
        ] + $extra], 201);
    }
}
