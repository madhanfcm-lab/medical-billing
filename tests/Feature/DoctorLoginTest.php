<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Giving an existing doctor a login from the doctors list, so they can consult and prescribe for their own patients. */
class DoctorLoginTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $rita;

    private Doctor $dr;

    private Branch $main;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->main = Branch::main();
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create()->assignRole('receptionist');
        $this->dr = Doctor::factory()->create(['name' => 'Dr. Meera Iyer', 'user_id' => null, 'phone' => '9876500001']);
    }

    private function create(array $over = [], ?Doctor $doctor = null, ?User $by = null)
    {
        return ($by ? $this->actingAs($by) : $this->actingAs($this->admin))->post('/doctors/'.($doctor ?? $this->dr)->id.'/login', $over + [
            'mode' => 'create', 'email' => 'meera@clinic.test', 'password' => 'Str0ng!Passw0rd', 'password_confirmation' => 'Str0ng!Passw0rd', 'branches' => [$this->main->id],
        ]);
    }

    public function test_the_admin_creates_a_login_and_the_doctor_can_use_it_for_their_own_patients_only(): void
    {
        $mine = Patient::factory()->create(['name' => 'Asha Mine']);
        $notMine = Patient::factory()->create(['name' => 'Bina Other']);
        $otherDr = Doctor::factory()->create(['user_id' => null]);
        Visit::factory()->create(['patient_id' => $mine->id, 'doctor_id' => $this->dr->id]);
        Visit::factory()->create(['patient_id' => $notMine->id, 'doctor_id' => $otherDr->id]);
        $visitsBefore = Visit::count();

        $this->create()->assertSessionHasNoErrors()->assertRedirect('/doctors');

        $user = User::where('email', 'meera@clinic.test')->firstOrFail();
        $this->assertTrue($user->hasRole('doctor'));
        $this->assertSame($user->id, $this->dr->fresh()->user_id);
        $this->assertSame('Dr. Meera Iyer', $user->name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame([$this->main->id], $user->branches()->pluck('branches.id')->all());
        $this->assertSame($visitsBefore, Visit::count(), 'the doctor\'s history changed');

        $this->actingAs($user)->get("/patients/{$mine->id}")->assertOk();
        $this->actingAs($user)->get("/patients/{$notMine->id}/records")->assertForbidden();
        $this->actingAs($user)->get('/appointments/queue')->assertOk();
    }

    public function test_the_new_login_can_really_sign_in(): void
    {
        $this->create()->assertSessionHasNoErrors();
        auth()->logout();
        $this->post('/login', ['email' => 'meera@clinic.test', 'password' => 'Str0ng!Passw0rd'])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_validation_and_duplicates_are_refused_and_create_nothing(): void
    {
        $users = User::count();
        $this->create(['email' => $this->rita->email])->assertSessionHasErrors('email');
        $this->create(['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->create(['password_confirmation' => 'different'])->assertSessionHasErrors('password');
        $this->create(['branches' => []])->assertSessionHasErrors('branches');
        $this->create(['email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->assertSame($users, User::count());
        $this->assertNull($this->dr->fresh()->user_id);

        $this->create()->assertSessionHasNoErrors();
        $this->create(['email' => 'second@clinic.test'])->assertSessionHasErrors('mode');   // already has a login
        $this->assertSame($users + 1, User::count());
    }

    public function test_an_existing_doctor_user_can_be_linked_but_nobody_else(): void
    {
        $free = User::factory()->create(['name' => 'Free Doc'])->assignRole('doctor');
        $nonDoctor = User::factory()->create()->assignRole('receptionist');
        $taken = User::factory()->create()->assignRole('doctor');
        Doctor::factory()->create(['user_id' => $taken->id]);

        $this->actingAs($this->admin)->post("/doctors/{$this->dr->id}/login", ['mode' => 'link', 'user_id' => $nonDoctor->id])->assertSessionHasErrors('user_id');
        $this->actingAs($this->admin)->post("/doctors/{$this->dr->id}/login", ['mode' => 'link', 'user_id' => $taken->id])->assertSessionHasErrors('user_id');
        $this->assertNull($this->dr->fresh()->user_id);
        $this->actingAs($this->admin)->post("/doctors/{$this->dr->id}/login", ['mode' => 'link', 'user_id' => $free->id])->assertSessionHasNoErrors();
        $this->assertSame($free->id, $this->dr->fresh()->user_id);
    }

    public function test_only_people_who_manage_users_can_do_it(): void
    {
        $this->create([], null, $this->rita)->assertForbidden();
        $this->create([], null, User::factory()->create()->assignRole('doctor'))->assertForbidden();
        $this->assertNull($this->dr->fresh()->user_id);
    }

    public function test_another_clinic_cannot_touch_this_doctor_or_link_this_clinics_users(): void
    {
        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $adminB = User::factory()->create(['organization_id' => $b->id])->assignRole('admin');
        $adminB->branches()->attach($branchB->id);
        $docB = Doctor::factory()->create(['user_id' => null]);
        $docB->forceFill(['organization_id' => $b->id])->save();
        $freeA = User::factory()->create()->assignRole('doctor');

        $this->create([], $this->dr, $adminB)->assertNotFound();
        $this->actingAs($adminB)->post("/doctors/{$docB->id}/login", ['mode' => 'link', 'user_id' => $freeA->id])->assertSessionHasErrors('user_id');   // a user of another clinic
        $this->assertNull($this->dr->fresh()->user_id);
        $this->assertNull($docB->fresh()->user_id);
        $this->actingAs($adminB)->post("/doctors/{$docB->id}/login", ['mode' => 'create', 'email' => 'b@beta.test', 'password' => 'Str0ng!Passw0rd', 'password_confirmation' => 'Str0ng!Passw0rd', 'branches' => [$branchB->id]])->assertSessionHasNoErrors();
        $this->assertSame($b->id, User::where('email', 'b@beta.test')->value('organization_id'));
    }

    public function test_the_doctors_list_shows_who_has_a_login(): void
    {
        $linked = Doctor::factory()->create(['name' => 'Dr. Linked', 'user_id' => User::factory()->create(['email' => 'linked@clinic.test'])->assignRole('doctor')->id]);
        $json = $this->actingAs($this->admin)->getJson('/doctors', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');
        $byName = collect($json)->keyBy('name');
        $this->assertStringContainsString('Give login', $byName['Dr. Meera Iyer']['login']);
        $this->assertStringContainsString('linked@clinic.test', $byName['Dr. Linked']['login']);
        $this->assertStringNotContainsString('Give login', $byName['Dr. Linked']['login']);
        $this->actingAs($this->admin)->get('/doctors')->assertOk()->assertSee('Login');
    }
}
