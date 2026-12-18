<?php

namespace Tests\Feature\PaisaPilot;

use Illuminate\Support\Facades\DB;

/** Test cases A1–A5, S8, S9 of the approved plan. */
class AuthTest extends PaisaPilotTestCase
{
    private function register(array $over = [])
    {
        return $this->pp('POST', 'auth/register', $over + [
            'name' => 'Asha', 'username' => 'asha', 'password' => self::PASSWORD, 'passwordConfirmation' => self::PASSWORD, 'device' => $this->device(),
        ]);
    }

    public function test_feature_off_and_registration_off(): void
    {
        config(['paisapilot.enabled' => false]);
        $this->pp('GET', 'config')->assertNotFound()->assertJsonPath('error.code', 'disabled');
        $this->register()->assertNotFound();

        config(['paisapilot.enabled' => true, 'paisapilot.registration' => false]);
        $this->pp('GET', 'config')->assertOk()->assertJsonPath('data.registrationOpen', false);
        $this->register()->assertForbidden()->assertJsonPath('error.code', 'registration_closed');
    }

    public function test_user_cap_closes_registration(): void
    {
        config(['paisapilot.max_users' => 1]);
        $this->account();
        $this->register(['username' => 'ravi'])->assertForbidden();
    }

    public function test_register_validates_and_returns_session_with_ten_codes(): void
    {
        $this->register(['passwordConfirmation' => 'something else entirely'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['passwordConfirmation']]]);
        $this->register(['password' => 'short', 'passwordConfirmation' => 'short'])->assertStatus(422);
        $this->register(['username' => 'A b'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['username']]]);
        $this->register(['email' => 'x@example.com'])->assertStatus(422);

        $data = $this->register(['username' => 'Asha'])->assertCreated()->assertHeader('Cache-Control', 'no-store, private')->json('data');
        $this->assertSame('asha', $data['user']['username']);
        $this->assertCount(10, $data['recoveryCodes']);
        $this->assertMatchesRegularExpression('/^[0-9A-Z]{5}-[0-9A-Z]{5}$/', $data['recoveryCodes'][0]);
        $this->register()->assertStatus(409)->assertJsonPath('error.code', 'username_taken');

        // nothing secret is stored or logged in clear text
        $secret = explode('|', $data['token'])[1];
        $dump = json_encode([DB::table('pp_users')->get(), DB::table('pp_tokens')->get(), DB::table('pp_recovery_codes')->get(), DB::table('pp_security_events')->get()]);
        foreach ([self::PASSWORD, $secret, $data['recoveryCodes'][0], '127.0.0.1'] as $clear) {
            $this->assertStringNotContainsString($clear, $dump);
        }
    }

    public function test_register_with_email_and_mobile_and_sign_in_with_either(): void
    {
        $new = fn (array $over = []) => $this->pp('POST', 'auth/register', $over + [
            'name' => 'Ravi', 'email' => 'Ravi@Example.com', 'phone' => '98765 43210',
            'password' => self::PASSWORD, 'passwordConfirmation' => self::PASSWORD, 'device' => $this->device(),
        ]);
        $new(['email' => 'not-an-email'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['email']]]);
        $new(['phone' => '12345'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['phone']]]);
        $user = $new()->assertCreated()->json('data.user');
        $this->assertSame(['ravi@example.com', '+919876543210'], [$user['email'], $user['phone']]);

        foreach (['ravi@example.com', ' RAVI@example.com ', '9876543210', '+91 98765-43210', $user['username']] as $identifier) {
            $this->pp('POST', 'auth/login', ['username' => $identifier, 'password' => self::PASSWORD, 'device' => $this->device()])->assertCreated();
        }
        $new(['phone' => '9000000000'])->assertStatus(409)->assertJsonPath('error.code', 'email_taken');
        $new(['email' => 'other@example.com', 'phone' => '+919876543210'])->assertStatus(409)->assertJsonPath('error.code', 'phone_taken');
    }

    public function test_login_same_error_for_unknown_user_and_rate_limit(): void
    {
        $this->account();
        $bad = fn (string $user) => $this->pp('POST', 'auth/login', ['username' => $user, 'password' => 'wrong password here', 'device' => $this->device()]);
        $a = $bad('asha')->assertUnauthorized()->json();
        $b = $bad('nobody')->assertUnauthorized()->json();
        $this->assertSame($a, $b);
        for ($i = 0; $i < 4; $i++) {
            $bad('asha');
        }
        $bad('asha')->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('error.code', 'rate_limited');
    }

    public function test_bulk_registration_is_limited(): void
    {
        foreach (['one', 'two', 'three'] as $name) {
            $this->register(['username' => $name])->assertCreated();
        }
        $this->register(['username' => 'four'])->assertStatus(429);
    }

    public function test_recovery_code_is_single_use_and_signs_out_other_devices(): void
    {
        [$token, , $data] = $this->account();
        $code = $data['recoveryCodes'][0];
        $body = ['username' => 'asha', 'recoveryCode' => strtolower($code), 'password' => 'a brand new password', 'passwordConfirmation' => 'a brand new password', 'device' => $this->device('device-0002')];

        $new = $this->pp('POST', 'auth/recover', $body)->assertCreated()->assertJsonPath('data.codesLeft', 9)->json('data.token');
        $this->pp('GET', 'me', null, $token)->assertUnauthorized();
        $this->pp('GET', 'me', null, $new)->assertOk();
        $this->pp('POST', 'auth/recover', $body)->assertUnauthorized()->assertJsonPath('error.code', 'invalid_recovery');

        // regeneration needs the password and voids the old codes
        $this->pp('POST', 'auth/recovery-codes', ['password' => 'nope nope nope'], $new)->assertForbidden();
        $this->pp('POST', 'auth/recovery-codes', ['password' => 'a brand new password'], $new)->assertOk()->assertJsonCount(10, 'data.recoveryCodes');
        $this->pp('POST', 'auth/recover', ['recoveryCode' => $data['recoveryCodes'][1]] + $body)->assertUnauthorized();
    }

    public function test_password_change_revokes_other_devices(): void
    {
        [$first] = $this->account();
        $second = $this->pp('POST', 'auth/login', ['username' => 'asha', 'password' => self::PASSWORD, 'device' => $this->device('device-0002')])->assertCreated()->json('data.token');
        $this->pp('PUT', 'auth/password', ['currentPassword' => self::PASSWORD, 'password' => 'another long password', 'passwordConfirmation' => 'another long password'], $second)->assertOk();
        $this->pp('GET', 'me', null, $first)->assertUnauthorized();
        $this->pp('GET', 'me', null, $second)->assertOk();
    }

    public function test_tokens_devices_and_logout(): void
    {
        [$token] = $this->account();
        $this->pp('GET', 'me')->assertUnauthorized();
        $this->pp('GET', 'me', null, $token.'x')->assertUnauthorized();
        $this->pp('GET', 'me', null, '999|'.str_repeat('a', 40))->assertUnauthorized();

        $login = fn (int $n) => $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$n"])
            ->pp('POST', 'auth/login', ['username' => 'asha', 'password' => self::PASSWORD, 'device' => $this->device("device-000$n")]);
        foreach ([2, 3, 4, 5] as $n) {
            $login($n)->assertCreated();
        }
        $login(6)->assertStatus(409)->assertJsonPath('error.code', 'device_limit');
        $login(2)->assertCreated();   // the same device signing in again is not a new one

        $devices = $this->pp('GET', 'devices', null, $token)->assertOk()->assertJsonCount(5, 'data')->json('data');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $devices[0]['lastSeenAt']);   // contract: ISO 8601 UTC
        $other = collect($devices)->firstWhere('current', false);
        $this->pp('DELETE', "devices/{$other['id']}", null, $token)->assertOk();
        $login(6)->assertCreated();

        $this->pp('POST', 'auth/logout', null, $token)->assertOk();
        $this->pp('GET', 'me', null, $token)->assertUnauthorized();

        DB::table('pp_tokens')->update(['expires_at' => now()->subMinute()]);
        $any = $this->pp('POST', 'auth/login', ['username' => 'asha', 'password' => self::PASSWORD, 'device' => $this->device('device-0009')])->assertCreated()->json('data.token');
        DB::table('pp_tokens')->update(['expires_at' => now()->subMinute()]);
        $this->pp('GET', 'me', null, $any)->assertUnauthorized()->assertJsonPath('error.code', 'token_expired');
    }

    public function test_profile_and_account_deletion(): void
    {
        [$token, $user] = $this->seeded();
        $this->account('ravi');
        $this->pp('PATCH', 'me', ['username' => 'ravi'], $token)->assertStatus(409);
        $this->pp('PATCH', 'me', ['findable' => false, 'name' => 'Asha K'], $token)->assertOk()->assertJsonPath('data.user.findable', false);
        $this->pp('GET', 'me', null, $token)->assertOk()->assertJsonPath('data.personalData.records', 2)->assertJsonPath('data.codesLeft', 10);

        $this->pp('DELETE', 'me', ['password' => 'wrong password here'], $token)->assertForbidden();
        $this->pp('DELETE', 'me', ['password' => self::PASSWORD], $token)->assertOk();
        foreach (['pp_accounts', 'pp_categories', 'pp_tokens', 'pp_devices', 'pp_recovery_codes', 'pp_mutations'] as $table) {
            $this->assertSame(0, DB::table($table)->where('user_id', $user)->count(), $table);
        }
        $this->assertSame(1, DB::table('pp_users')->count());
    }

    public function test_unknown_path_and_wrong_data_version_use_the_module_error_shape(): void
    {
        $this->pp('GET', 'nothing-here')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->pp('GET', 'config', null, null, ['X-PP-Schema-Version' => '2'])->assertStatus(426)->assertJsonPath('error.code', 'upgrade_required');
    }

    public function test_prune_runs(): void
    {
        $this->account();
        DB::table('pp_security_events')->update(['created_at' => now()->subDays(100)]);
        $this->artisan('paisapilot:prune')->assertSuccessful();
        $this->assertSame(0, DB::table('pp_security_events')->count());
    }
}
