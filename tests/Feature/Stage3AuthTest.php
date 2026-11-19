<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Branch;
use App\Models\User;
use App\Services\ApiTokenService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Staff password rule, ending other sessions and API tokens on a password change, per-IP login throttles. */
class Stage3AuthTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
    }

    private function newUser(array $over = []): array
    {
        return array_merge([
            'name' => 'Nurse Nila', 'email' => 'nila@example.test', 'phone' => '9811100077', 'role' => 'receptionist', 'is_active' => 1,
            'password' => 'abcd1234', 'password_confirmation' => 'abcd1234', 'branches' => [Branch::main()->id],
        ], $over);
    }

    public function test_staff_passwords_need_letters_and_numbers_everywhere(): void
    {
        $this->actingAs($this->admin)->post('/users', $this->newUser(['password' => 'onlyletters', 'password_confirmation' => 'onlyletters']))->assertSessionHasErrors('password');
        $this->post('/users', $this->newUser(['password' => '1234567890', 'password_confirmation' => '1234567890']))->assertSessionHasErrors('password');
        $this->post('/users', $this->newUser())->assertSessionHasNoErrors();

        $user = User::where('email', 'nila@example.test')->firstOrFail();
        $this->put("/users/{$user->id}", $this->newUser(['password' => 'allletters', 'password_confirmation' => 'allletters']))->assertSessionHasErrors('password');

        $this->from('/profile')->put('/password', ['current_password' => 'password', 'password' => 'allletters', 'password_confirmation' => 'allletters'])
            ->assertSessionHasErrorsIn('updatePassword', 'password');
    }

    public function test_a_password_change_revokes_api_tokens_and_ends_other_sessions(): void
    {
        $tokens = app(ApiTokenService::class);
        $this->admin->assignRole('admin');
        [$token] = $tokens->issue($this->admin, 'phone');

        // this browser signs in and works
        $this->actingAs($this->admin)->get('/profile')->assertOk();

        // the same person changes the password here: this session carries on...
        $this->from('/profile')->put('/password', ['current_password' => 'password', 'password' => 'brandnew99', 'password_confirmation' => 'brandnew99'])
            ->assertSessionHasNoErrors();
        $this->get('/profile')->assertOk();
        $this->assertNotNull($token->fresh()->revoked_at);

        // ...but a session that still holds the old password is thrown out
        $other = $this->withSession(['password_hash_web' => 'hash-of-the-old-password']);
        $other->get('/profile')->assertRedirect(route('login'));
    }

    public function test_an_admin_reset_revokes_the_targets_tokens(): void
    {
        $nila = User::factory()->create(['email' => 'nila@example.test'])->assignRole('receptionist');
        [$token] = app(ApiTokenService::class)->issue($nila, 'phone');

        $this->actingAs($this->admin)->put("/users/{$nila->id}", $this->newUser(['password' => 'Reset1234', 'password_confirmation' => 'Reset1234']))->assertSessionHasNoErrors();

        $this->assertNotNull($token->fresh()->revoked_at);
        $this->assertSame(0, ApiToken::query()->where('user_id', $nila->id)->whereNull('revoked_at')->count());
    }

    public function test_staff_login_is_throttled_per_address_across_accounts(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post('/login', ['email' => "nobody{$i}@example.test", 'password' => 'wrong-pass1'])->assertSessionHasErrors('email');
        }
        // a different account, never tried before, from the same address: now refused (even with the right password)
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_user_and_patient_changes_are_audited_without_secrets(): void
    {
        $this->actingAs($this->admin)->post('/users', $this->newUser())->assertSessionHasNoErrors();
        $nila = User::where('email', 'nila@example.test')->firstOrFail();
        $this->assertDatabaseHas('activity_logs', ['subject_type' => User::class, 'subject_id' => $nila->id, 'event' => 'created', 'user_id' => $this->admin->id]);

        $this->put("/users/{$nila->id}", $this->newUser(['role' => 'doctor', 'password' => 'Reset1234', 'password_confirmation' => 'Reset1234']))->assertSessionHasNoErrors();

        $roleLog = \App\Models\ActivityLog::where('subject_type', User::class)->where('subject_id', $nila->id)->where('event', 'role changed')->latest('id')->firstOrFail();
        $this->assertSame('receptionist', $roleLog->old_values['role']);
        $this->assertSame('doctor', $roleLog->new_values['role']);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => User::class, 'subject_id' => $nila->id, 'event' => 'password reset']);

        $all = \App\Models\ActivityLog::where('subject_type', User::class)->get()->map(fn ($l) => json_encode([$l->old_values, $l->new_values]))->implode('');
        $this->assertStringNotContainsString('Reset1234', $all);
        $this->assertStringNotContainsString('abcd1234', $all);
        $this->assertStringNotContainsString('$2y$', $all);   // no password hash either
        $this->assertStringNotContainsString('remember_token', $all);

        $this->put("/users/{$nila->id}", $this->newUser(['role' => 'doctor', 'is_active' => 0]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('activity_logs', ['subject_type' => User::class, 'subject_id' => $nila->id, 'event' => 'deactivated']);

        $patient = \App\Models\Patient::factory()->create(['phone' => '9811100001']);
        $this->put("/patients/{$patient->id}", ['name' => $patient->name, 'gender' => 'male', 'phone' => '9811100002'])->assertSessionHasNoErrors();
        $log = \App\Models\ActivityLog::where('subject_type', \App\Models\Patient::class)->where('subject_id', $patient->id)->where('event', 'updated')->firstOrFail();
        $this->assertSame('9811100002', $log->new_values['phone']);
        $this->assertSame($this->admin->id, $log->user_id);
    }

    public function test_changing_your_own_email_makes_it_unconfirmed_again(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->admin->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($this->admin)->patch('/profile', ['name' => 'New Name', 'email' => $this->admin->email])->assertSessionHasNoErrors();
        $this->assertNotNull($this->admin->fresh()->email_verified_at);   // same address: still confirmed

        $this->patch('/profile', ['name' => 'New Name', 'email' => 'changed@example.test'])->assertSessionHasNoErrors();
        $this->assertNull($this->admin->fresh()->email_verified_at);
        \Illuminate\Support\Facades\Notification::assertNothingSent();   // confirmation is off by default, so nothing is enforced or sent
    }
}
