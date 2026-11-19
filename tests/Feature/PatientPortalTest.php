<?php

namespace Tests\Feature;

use App\Models\Doctor;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\UsesClinicAddress;
use Tests\TestCase;

/** The patient portal: staff give a patient a login, and the patient sees only their own visits, treatment, bills and payments. */
class PatientPortalTest extends TestCase
{
    use UsesClinicAddress;
    use RefreshDatabase;

    private User $admin;

    private Patient $asha;

    private Patient $ravi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->asha = Patient::factory()->create(['name' => 'Asha Verma', 'phone' => '9876543210']);
        $this->ravi = Patient::factory()->create(['name' => 'Ravi Kumar', 'phone' => '9811111111']);
    }

    private function grant(Patient $p): string
    {
        $r = $this->actingAs($this->admin)->post("/patients/{$p->id}/portal")->assertRedirect();
        $pw = session('portal_credentials')['password'];
        auth()->logout();   // back to nobody
        $this->flushSession();

        return $pw;
    }

    private function signIn(Patient $p, string $password): void
    {
        $this->post('/patient/login', ['uhid' => $p->uhid, 'password' => $password])->assertRedirect();
    }

    private function bill(Patient $p, string $price = '2500'): Invoice
    {
        $svc = Service::factory()->create(['name' => 'Scaling', 'default_price' => $price, 'gst_percent' => 0]);
        $this->actingAs($this->admin)->post('/invoices', ['patient_id' => $p->id, 'invoice_date' => today()->toDateString(), 'items' => [['service_id' => $svc->id, 'quantity' => 1, 'unit_price' => $price, 'discount_amount' => 0, 'gst_percent' => 0]],
            'discount_type' => 'amount', 'discount_value' => 0, 'pay_amount' => 1000, 'pay_mode' => 'cash'])->assertSessionHasNoErrors();
        $inv = Invoice::latest('id')->firstOrFail();
        $this->post('/logout');
        $this->flushSession();

        return $inv;
    }

    public function test_staff_give_access_and_the_password_is_shown_once_and_stored_hashed(): void
    {
        $this->actingAs($this->admin)->post("/patients/{$this->asha->id}/portal")->assertRedirect()->assertSessionHas('portal_credentials');
        $cred = session('portal_credentials');
        $this->assertSame($this->asha->uhid, $cred['uhid']);
        $account = PatientAccount::firstOrFail();
        $this->assertTrue(Hash::check($cred['password'], $account->password));
        $this->assertNotSame($cred['password'], $account->password);
        $this->assertTrue($account->must_change_password);

        $this->get("/patients/{$this->asha->id}")->assertOk()->assertSee('Patient portal');
        $this->post("/patients/{$this->asha->id}/portal")->assertSessionHas('error');   // not twice
        $this->assertDatabaseHas('activity_logs', ['event' => 'portal access granted']);
    }

    public function test_only_staff_with_patient_permission_can_manage_access(): void
    {
        $doctor = User::factory()->create()->assignRole('doctor');
        $this->actingAs($doctor)->post("/patients/{$this->asha->id}/portal")->assertForbidden();
        $this->assertSame(0, PatientAccount::count());
    }

    public function test_the_patient_signs_in_with_uhid_and_must_choose_a_new_password_first(): void
    {
        $pw = $this->grant($this->asha);

        $this->post('/patient/login', ['uhid' => $this->asha->uhid, 'password' => 'wrong'])->assertSessionHasErrors('uhid');
        $this->signIn($this->asha, $pw);
        $this->get('/patient')->assertRedirect('/my-clinic/patient/password');
        $this->get('/patient/password')->assertOk()->assertSee('Choose your own password');

        $this->put('/patient/password', ['current_password' => $pw, 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->put('/patient/password', ['current_password' => $pw, 'password' => 'Smile2026x', 'password_confirmation' => 'Smile2026x'])->assertRedirect('/my-clinic/patient');
        $this->get('/patient')->assertOk()->assertSee('Hello, Asha')->assertSee($this->asha->uhid);
    }

    public function test_a_patient_sees_their_visits_treatment_bills_and_payments(): void
    {
        $doc = Doctor::factory()->create(['name' => 'Dr. Surya']);
        Visit::factory()->create(['patient_id' => $this->asha->id, 'doctor_id' => $doc->id, 'chief_complaint' => 'Pain in lower tooth', 'diagnosis' => 'Deep cavity', 'treatment_given' => 'Root canal started', 'notes' => 'STAFF-ONLY-NOTE']);
        $inv = $this->bill($this->asha);
        $pw = $this->grant($this->asha);
        $account = PatientAccount::firstOrFail();
        $account->forceFill(['must_change_password' => false])->save();
        $this->signIn($this->asha, $pw);

        $this->get('/patient')->assertOk()->assertSee('Amount due')->assertSee('1,500');
        $this->get('/patient/visits')->assertOk()->assertSee('Dr. Surya')->assertSee('Root canal started');
        $visit = Visit::firstOrFail();
        $this->get("/patient/visits/{$visit->id}")->assertOk()->assertSee('Deep cavity')->assertSee('Pain in lower tooth')->assertDontSee('STAFF-ONLY-NOTE');
        $this->get('/patient/bills')->assertOk()->assertSee($inv->invoice_number)->assertSee('Receipt');
        $this->get("/patient/bills/{$inv->id}")->assertOk()->assertSee('Scaling')->assertSee('Balance due');
    }

    public function test_a_cancelled_bill_shows_the_patient_no_staff_reason(): void
    {
        $inv = $this->bill($this->asha);
        $this->actingAs($this->admin)->post("/invoices/{$inv->id}/cancel", ['reason' => 'STAFF-ONLY-REASON typed wrong patient'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $inv->fresh()->status->value ?? $inv->fresh()->status);
        $pw = $this->grant($this->asha);
        PatientAccount::firstOrFail()->forceFill(['must_change_password' => false])->save();
        $this->signIn($this->asha, $pw);

        $this->get("/patient/bills/{$inv->id}")->assertOk()->assertSee('This bill was cancelled.')->assertDontSee('STAFF-ONLY-REASON');
    }

    public function test_a_patient_can_never_see_another_patients_record(): void
    {
        $inv = $this->bill($this->ravi);
        $visit = Visit::factory()->create(['patient_id' => $this->ravi->id, 'chief_complaint' => 'Ravi secret complaint']);
        $pw = $this->grant($this->asha);
        PatientAccount::firstOrFail()->forceFill(['must_change_password' => false])->save();
        $this->signIn($this->asha, $pw);

        $this->get("/patient/bills/{$inv->id}")->assertNotFound();
        $this->get("/patient/visits/{$visit->id}")->assertNotFound();
        $this->get('/patient')->assertOk()->assertDontSee('Ravi')->assertDontSee($inv->invoice_number);
    }

    public function test_the_portal_is_closed_to_signed_out_visitors_and_staff_logins_do_not_open_it(): void
    {
        $this->get('/patient')->assertRedirect('/my-clinic/patient/login');
        $this->get('/patient/bills/1')->assertRedirect('/my-clinic/patient/login');
        $this->actingAs($this->admin)->get('/patient')->assertRedirect('/my-clinic/patient/login');   // a staff session is not a patient session
        $this->get('/patient/login')->assertOk()->assertSee('Patient sign in')->assertSee('noindex', false);
    }

    public function test_switching_access_off_or_resetting_the_password_locks_the_patient_out(): void
    {
        $pw = $this->grant($this->asha);
        PatientAccount::firstOrFail()->forceFill(['must_change_password' => false])->save();
        $this->signIn($this->asha, $pw);
        $this->get('/patient')->assertOk();

        $this->post('/logout');   // staff side
        $this->actingAs($this->admin)->post("/patients/{$this->asha->id}/portal/toggle")->assertSessionHas('success');
        $this->assertFalse(PatientAccount::firstOrFail()->is_active);

        $this->app['auth']->forgetGuards();
        $this->get('/patient')->assertRedirect('/my-clinic/patient/login');   // the patient's open session is ended as soon as access is switched off
        $this->flushSession();
        $this->post('/patient/login', ['uhid' => $this->asha->uhid, 'password' => $pw])->assertSessionHasErrors('uhid');

        $this->actingAs($this->admin)->post("/patients/{$this->asha->id}/portal/toggle");
        $this->post("/patients/{$this->asha->id}/portal/reset")->assertSessionHas('portal_credentials');
        $new = session('portal_credentials')['password'];
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->post('/patient/login', ['uhid' => $this->asha->uhid, 'password' => $pw])->assertSessionHasErrors('uhid');   // the old one is dead
        $this->post('/patient/login', ['uhid' => $this->asha->uhid, 'password' => $new])->assertRedirect();
    }

    public function test_repeated_wrong_passwords_are_slowed_down(): void
    {
        $this->grant($this->asha);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/patient/login', ['uhid' => $this->asha->uhid, 'password' => 'nope'.$i]);
        }
        $this->post('/patient/login', ['uhid' => $this->asha->uhid, 'password' => 'nope'])->assertSessionHasErrors(['uhid' => 'Too many attempts. Please wait a few minutes and try again.']);
    }

    public function test_the_portal_pages_are_not_for_search_engines(): void
    {
        $this->get('/patient/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_portal_login_is_throttled_per_address_across_uhids(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post('/patient/login', ['uhid' => "UNKNOWN{$i}", 'password' => 'wrong-pass1'])->assertSessionHasErrors('uhid');
        }
        $pw = $this->grant($this->asha);
        // a UHID never tried before, from the same address: refused even with the right password
        $this->post('/patient/login', ['uhid' => $this->asha->uhid, 'password' => $pw])->assertSessionHasErrors('uhid');
        $this->assertGuest('patient');
    }

    public function test_staff_can_view_the_portal_as_the_patient_without_the_password(): void
    {
        $this->actingAs($this->admin)->post("/patients/{$this->asha->id}/portal/view-as")->assertSessionHas('error');   // no account yet
        $this->post("/patients/{$this->asha->id}/portal");
        $inv = $this->bill($this->asha);
        $this->actingAs($this->admin);

        $this->post("/patients/{$this->asha->id}/portal/view-as")->assertRedirect('/patient');
        $this->get('/patient')->assertOk()->assertSee('Staff view')->assertSee('Hello, Asha');   // the first-login password change is not forced on staff
        $this->get("/patient/bills/{$inv->id}")->assertOk();
        $this->put('/patient/password', ['current_password' => 'x', 'password' => 'Newpass123', 'password_confirmation' => 'Newpass123'])->assertForbidden();
        $this->assertDatabaseHas('activity_logs', ['event' => 'portal viewed as patient']);

        $this->post('/patient/exit-view')->assertRedirect("/my-clinic/patients/{$this->asha->id}");
        $this->get('/patient')->assertRedirect('/my-clinic/patient/login');
    }

    public function test_only_staff_who_may_manage_patients_can_view_as_a_patient(): void
    {
        $this->actingAs($this->admin)->post("/patients/{$this->asha->id}/portal");
        $this->actingAs(User::factory()->create()->assignRole('doctor'))->post("/patients/{$this->asha->id}/portal/view-as")->assertForbidden();
    }

    public function test_an_unknown_uhid_gets_the_same_polite_answer_and_never_an_error_page(): void
    {
        $this->post('/patient/login', ['uhid' => 'NO-SUCH-UHID', 'password' => 'whatever1'])->assertSessionHasErrors('uhid');
        $this->post('/patient/login', ['uhid' => $this->ravi->uhid, 'password' => 'whatever1'])->assertSessionHasErrors('uhid');   // a real patient with no portal access yet
    }
}
