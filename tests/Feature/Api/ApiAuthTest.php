<?php

namespace Tests\Feature\Api;

use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/** Phase 10: signing in, tokens, logout, expiry, throttling, and who may use the API at all. */
class ApiAuthTest extends ApiTestCase
{
    private function login(array $over = [], array $headers = [])
    {
        return $this->api('POST', '/auth/login', array_merge(['email' => $this->rita->email, 'password' => 'password', 'device_name' => 'Rita phone'], $over), null, $headers);
    }

    public function test_login_issues_a_token_and_describes_the_person(): void
    {
        $r = $this->login()->assertCreated()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.role', 'receptionist')
            ->assertJsonPath('data.user.email', $this->rita->email)
            ->assertJsonPath('data.branches.0.id', $this->main->id)
            ->assertJsonStructure(['data' => ['token', 'expires_at', 'abilities', 'user' => ['id', 'name', 'permissions'], 'branches'], 'message']);

        $plain = $r->json('data.token');
        $this->assertMatchesRegularExpression('/^\d+\|[A-Za-z0-9]{40}$/', $plain);
        $this->assertContains('patients.view', $r->json('data.user.permissions'));
        $this->assertNoInternalColumns($this->api('GET', '/auth/me', [], $plain));
        $this->assertStringNotContainsString('password', $r->getContent());

        // only a hash is stored: the secret is nowhere in the database
        $secret = explode('|', $plain)[1];
        $row = ApiToken::query()->firstOrFail();
        $this->assertSame(hash('sha256', $secret), $row->token);
        $this->assertStringNotContainsString($secret, json_encode(DB::table('api_tokens')->get()));
        $this->assertSame(['*'], $row->abilities);
        $this->assertTrue($row->expires_at->isFuture());
        $this->assertSame('Rita phone', $row->name);
        $this->assertEmpty($r->headers->getCookies(), 'no session or cookie is created');
    }

    public function test_login_is_audited_without_the_secret(): void
    {
        $plain = $this->login()->json('data.token');

        $log = ActivityLog::withoutGlobalScopes()->where('subject_type', 'api_token')->firstOrFail();
        $this->assertSame('created', $log->event);
        $this->assertSame($this->rita->id, $log->user_id);
        $this->assertSame($this->main->id, $log->branch_id);
        $this->assertSame($this->org->id, $log->organization_id);
        $this->assertStringNotContainsString(explode('|', $plain)[1], json_encode($log->toArray()));
    }

    public function test_wrong_password_and_unknown_email_look_the_same(): void
    {
        $wrong = $this->login(['password' => 'nope'])->assertUnauthorized();
        $unknown = $this->login(['email' => 'ghost@example.com'])->assertUnauthorized();

        $this->assertSame($wrong->json('message'), $unknown->json('message'));
        $this->assertSame(0, ApiToken::query()->count());
    }

    public function test_login_validates_its_input(): void
    {
        $this->api('POST', '/auth/login', [])->assertStatus(422)->assertJsonValidationErrors(['email', 'password']);
        $this->login(['email' => 'not-an-email'])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->login(['abilities' => ['hack:everything']])->assertStatus(422)->assertJsonValidationErrors(['abilities.0']);
    }

    public function test_repeated_bad_passwords_are_locked_out_with_429(): void
    {
        foreach (range(1, 5) as $i) {
            $this->login(['password' => 'wrong'])->assertUnauthorized();
        }

        // the sixth try is refused even with the right password, and says when to retry
        $r = $this->login(['password' => 'password'])->assertStatus(429);
        $this->assertNotNull($r->headers->get('Retry-After'));
        $this->assertSame(0, ApiToken::query()->count());

        // another e-mail from the same address is not locked by this one
        $this->login(['email' => $this->admin->email])->assertCreated();
    }

    public function test_the_per_address_login_ceiling_stops_spraying_many_emails(): void
    {
        config(['api.login_attempts_per_ip' => 3]);
        foreach (range(1, 3) as $i) {
            $this->login(['email' => "user{$i}@example.com", 'password' => 'x'])->assertUnauthorized();
        }
        $this->login(['email' => 'user9@example.com', 'password' => 'x'])->assertStatus(429);
    }

    public function test_me_needs_a_token_and_returns_the_person_clinic_and_branches(): void
    {
        $this->api('GET', '/auth/me')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');

        $this->api('GET', '/auth/me', [], $this->rita)->assertOk()
            ->assertJsonPath('data.user.name', 'Rita')
            ->assertJsonPath('data.clinic.name', $this->org->name)
            ->assertJsonPath('data.current_branch.id', $this->main->id)
            ->assertJsonPath('data.subscription.read_only', false)
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.organization_id');
    }

    public function test_malformed_unknown_and_tampered_tokens_are_refused(): void
    {
        $good = $this->tokenFor($this->rita);
        [$id, $secret] = explode('|', $good);

        foreach (['', 'garbage', '1', $id.'|', '|'.$secret, $id.'|'.strrev($secret), '999999|'.$secret, 'abc|'.$secret, $id.'|'.str_repeat('a', 500)] as $bad) {
            $this->api('GET', '/auth/me', [], $bad)->assertUnauthorized();
        }
        // the id of one token with the secret of another
        $other = explode('|', $this->tokenFor($this->admin));
        $this->api('GET', '/auth/me', [], $id.'|'.$other[1])->assertUnauthorized();
        $this->api('GET', '/auth/me', [], $good)->assertOk();
    }

    public function test_logout_revokes_the_token_for_good(): void
    {
        $plain = $this->tokenFor($this->rita);
        $this->api('GET', '/patients', [], $plain)->assertOk();

        $this->api('POST', '/auth/logout', [], $plain)->assertOk()->assertJsonPath('message', 'Signed out.');

        $this->api('GET', '/patients', [], $plain)->assertUnauthorized();
        $this->api('POST', '/auth/logout', [], $plain)->assertUnauthorized();
        $this->assertNotNull(ApiToken::query()->firstOrFail()->revoked_at);
        $this->assertSame(1, ActivityLog::withoutGlobalScopes()->where('subject_type', 'api_token')->where('event', 'revoked')->count());
    }

    public function test_logout_only_ends_that_device_and_logout_all_ends_every_device(): void
    {
        $phone = $this->tokenFor($this->rita);
        $tablet = $this->tokenFor($this->rita);
        $someoneElse = $this->tokenFor($this->admin);

        $this->api('POST', '/auth/logout', [], $phone)->assertOk();
        $this->api('GET', '/auth/me', [], $tablet)->assertOk();

        $this->api('POST', '/auth/logout-all', [], $tablet)->assertOk()->assertJsonPath('meta.revoked', 1);
        $this->api('GET', '/auth/me', [], $tablet)->assertUnauthorized();
        $this->api('GET', '/auth/me', [], $someoneElse)->assertOk();   // never touches another person's tokens
    }

    public function test_an_expired_token_is_refused(): void
    {
        $plain = $this->tokenFor($this->rita);
        $this->api('GET', '/auth/me', [], $plain)->assertOk();

        $this->travel((int) config('api.token_ttl_days') + 1)->days();

        $this->api('GET', '/auth/me', [], $plain)->assertUnauthorized();
    }

    public function test_last_used_is_recorded(): void
    {
        $plain = $this->tokenFor($this->rita);
        $this->assertNull(ApiToken::query()->first()->last_used_at);

        $this->api('GET', '/auth/me', [], $plain)->assertOk();

        $this->assertNotNull(ApiToken::query()->first()->last_used_at);
    }

    public function test_a_token_can_be_limited_to_some_abilities(): void
    {
        $plain = $this->login(['abilities' => ['patients:read']])->assertCreated()->assertJsonPath('data.abilities', ['patients:read'])->json('data.token');

        $this->api('GET', '/patients', [], $plain)->assertOk();
        $this->api('GET', '/invoices', [], $plain)->assertForbidden();
        $this->api('GET', '/appointments', [], $plain)->assertForbidden();
        $this->api('POST', '/appointments', [], $plain)->assertForbidden();   // the ability check comes before validation
    }

    public function test_ability_and_permission_must_both_allow(): void
    {
        $wide = $this->tokenFor($this->doctorUser);   // every ability, but a doctor has no appointments.manage
        $this->api('POST', '/appointments', [], $wide)->assertForbidden();
    }

    public function test_deactivated_person_cannot_sign_in_and_loses_the_token_at_once(): void
    {
        $plain = $this->tokenFor($this->rita);
        $this->rita->forceFill(['is_active' => false])->save();

        $this->api('GET', '/patients', [], $plain)->assertForbidden();
        $this->login()->assertForbidden();
        $this->assertSame(1, ApiToken::query()->count(), 'no new token was issued');
    }

    public function test_suspended_clinic_cannot_use_the_api(): void
    {
        $plain = $this->tokenFor($this->rita);
        $this->org->forceFill(['is_active' => false])->save();

        $this->api('GET', '/patients', [], $plain)->assertForbidden();
        $this->login()->assertForbidden();
    }

    public function test_removing_the_api_permission_switches_a_role_off(): void
    {
        $plain = $this->tokenFor($this->rita);
        Permission::findByName('api.access')->roles()->detach();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->api('GET', '/patients', [], $plain)->assertForbidden();
        $this->login()->assertForbidden();
    }

    public function test_the_platform_owner_has_no_api(): void
    {
        $owner = User::factory()->create(['organization_id' => null]);
        $owner->forceFill(['is_super_admin' => true])->save();

        $this->api('POST', '/auth/login', ['email' => $owner->email, 'password' => 'password'])->assertForbidden();
    }

    public function test_unverified_email_is_refused_when_verification_is_required(): void
    {
        config(['clinic.require_email_verification' => true]);
        $this->rita->forceFill(['email_verified_at' => null])->save();

        $this->login()->assertForbidden();
    }

    public function test_a_clinics_own_address_only_admits_its_own_people(): void
    {
        config(['clinic.base_domain' => 'example.test']);
        Organization::create(['name' => 'Beta Clinic', 'subdomain' => 'beta', 'max_branches' => 1, 'is_active' => true]);
        $this->org->forceFill(['subdomain' => 'alpha'])->save();
        $creds = ['email' => $this->rita->email, 'password' => 'password'];

        $this->api('POST', '/auth/login', $creds, null, ['Host' => 'beta.example.test'])->assertUnauthorized();
        $this->api('POST', '/auth/login', $creds, null, ['Host' => 'alpha.example.test'])->assertCreated();
        $this->api('POST', '/auth/login', [], null, ['Host' => 'ghost.example.test'])->assertNotFound();
    }

    public function test_the_oldest_tokens_go_when_a_person_holds_too_many(): void
    {
        config(['api.max_tokens_per_user' => 2]);
        $first = $this->tokenFor($this->rita);
        $second = $this->tokenFor($this->rita);
        $third = $this->tokenFor($this->rita);

        $this->api('GET', '/auth/me', [], $first)->assertUnauthorized();
        $this->api('GET', '/auth/me', [], $second)->assertOk();
        $this->api('GET', '/auth/me', [], $third)->assertOk();
    }

    public function test_calls_are_rate_limited_per_token_and_the_limit_does_not_hit_other_tokens(): void
    {
        config(['api.rate_limit_per_token' => 3]);
        $mine = $this->tokenFor($this->rita);
        $theirs = $this->tokenFor($this->admin);

        foreach (range(1, 3) as $i) {
            $this->api('GET', '/auth/me', [], $mine)->assertOk();
        }
        $r = $this->api('GET', '/auth/me', [], $mine)->assertStatus(429)->assertJsonPath('message', 'Too many requests. Slow down and try again shortly.');
        $this->assertNotNull($r->headers->get('Retry-After'));

        $this->api('GET', '/auth/me', [], $theirs)->assertOk();
    }

    public function test_guessing_tokens_is_limited_per_address(): void
    {
        config(['api.rate_limit_per_ip' => 4]);
        foreach (range(1, 4) as $i) {
            $this->api('GET', '/auth/me', [], "{$i}|".str_repeat('x', 40))->assertUnauthorized();
        }
        $this->api('GET', '/auth/me', [], '9|'.str_repeat('y', 40))->assertStatus(429);
    }

    public function test_every_private_endpoint_needs_a_token_and_login_is_the_only_public_one(): void
    {
        foreach ([
            ['GET', '/auth/me'], ['POST', '/auth/logout'], ['POST', '/auth/logout-all'], ['GET', '/patients'], ['GET', '/patients/1'], ['GET', '/doctors'],
            ['GET', '/appointments'], ['GET', '/appointments/1'], ['POST', '/appointments'], ['GET', '/visits'], ['GET', '/visits/1'],
            ['GET', '/invoices'], ['GET', '/invoices/1'], ['GET', '/payments'], ['GET', '/payments/1'],
            ['GET', '/treatment-plans'], ['GET', '/treatment-plans/1'], ['GET', '/dashboard/summary'],
        ] as [$method, $uri]) {
            $this->api($method, $uri)->assertUnauthorized();
            $this->api($method, $uri, [], 'junk')->assertUnauthorized();
        }
    }

    public function test_a_web_session_does_not_open_the_api(): void
    {
        $this->defaultHeaders = [];
        $this->actingAs($this->admin)->getJson('/api/v1/patients')->assertUnauthorized();
    }

    public function test_errors_are_json_with_no_internals(): void
    {
        $this->api('GET', '/nothing-here', [], $this->rita)->assertNotFound()->assertExactJson(['message' => 'Not found.']);
        $this->api('GET', '/patients/999999', [], $this->rita)->assertNotFound()->assertExactJson(['message' => 'Not found.']);
        $this->api('GET', '/patients/abc', [], $this->rita)->assertNotFound();
        $this->api('DELETE', '/patients/1', [], $this->rita)->assertStatus(405)->assertJsonPath('message', 'Method not allowed.');
        $this->api('GET', '/patients', [], $this->rita)->assertHeader('Cache-Control', 'no-store, private');
    }
}
