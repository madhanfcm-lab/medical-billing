<?php

namespace Tests\Feature;

use App\Enums\FollowUpStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\FollowUp;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Follow-ups: log how the patient was reached, edit, and turn one into an appointment; plus the patient picker lists everybody. */
class FollowUpFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Patient $asha;

    private Doctor $rao;

    private FollowUp $fu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(today()->setTime(8, 0));
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->asha = Patient::factory()->create(['name' => 'Asha Verma', 'phone' => '9876543210']);
        $this->rao = Doctor::factory()->create(['name' => 'Dr. Rao']);
        $this->fu = FollowUp::factory()->create(['patient_id' => $this->asha->id, 'doctor_id' => $this->rao->id, 'follow_up_date' => today()->addDays(3)->toDateString(), 'reason' => 'Wire adjustment', 'status' => FollowUpStatus::Scheduled]);
    }

    public function test_a_contact_is_logged_with_how_and_what_was_said_and_the_follow_up_stays_open(): void
    {
        $this->actingAs($this->admin)->post("/follow-ups/{$this->fu->id}/contact", ['via' => 'whatsapp', 'note' => 'Will come Saturday'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $f = $this->fu->fresh();
        $this->assertSame('whatsapp', $f->contact_mode->value);
        $this->assertSame($this->admin->id, $f->contacted_by);
        $this->assertSame('Will come Saturday', $f->contact_note);
        $this->assertStringContainsString('WhatsApp', $f->notes);
        $this->assertSame(FollowUpStatus::Scheduled, $f->status);

        $this->get("/follow-ups/{$this->fu->id}")->assertOk()->assertSee('Last contact')->assertSee('WhatsApp')->assertSee('Log contact')->assertSee('Book appointment');
        $this->post("/follow-ups/{$this->fu->id}/contact", ['via' => 'carrier-pigeon'])->assertSessionHasErrors('via');
        $this->post("/follow-ups/{$this->fu->id}/contact", [])->assertSessionHasErrors('via');
    }

    public function test_a_follow_up_can_be_edited_while_it_is_open_but_not_afterwards(): void
    {
        $this->actingAs($this->admin)->get("/follow-ups/{$this->fu->id}/edit")->assertOk()->assertSee('Edit follow-up');
        $other = Doctor::factory()->create(['name' => 'Dr. Iyer']);
        $this->put("/follow-ups/{$this->fu->id}", ['doctor_id' => $other->id, 'follow_up_date' => today()->addDays(5)->toDateString(), 'follow_up_time' => '16:30', 'reason' => 'Brace check', 'notes' => 'Bring the retainer'])->assertRedirect("/follow-ups/{$this->fu->id}");
        $f = $this->fu->fresh();
        $this->assertSame('Brace check', $f->reason);
        $this->assertSame($other->id, $f->doctor_id);
        $this->assertSame(today()->addDays(5)->toDateString(), $f->follow_up_date->toDateString());

        $this->put("/follow-ups/{$this->fu->id}", ['doctor_id' => $other->id, 'follow_up_date' => today()->subDay()->toDateString(), 'reason' => 'x'])->assertSessionHasErrors('follow_up_date');   // a new date must not be in the past

        $this->post("/follow-ups/{$this->fu->id}/complete");
        $this->get("/follow-ups/{$this->fu->id}/edit")->assertForbidden();
    }

    public function test_booking_an_appointment_from_a_follow_up_prefills_it_and_completes_the_follow_up(): void
    {
        $this->actingAs($this->admin)->get('/appointments/create?follow_up='.$this->fu->id)->assertOk()->assertSee('Booking from a follow-up')->assertSee('Wire adjustment')->assertSee('Asha Verma')->assertSee('name="follow_up_id"', false);

        $this->post('/appointments', ['patient_id' => $this->asha->id, 'doctor_id' => $this->rao->id, 'appointment_date' => today()->addDays(3)->toDateString(), 'appointment_time' => '11:00', 'duration_minutes' => 15, 'reason' => 'Wire adjustment', 'follow_up_id' => $this->fu->id])
            ->assertSessionHasNoErrors();
        $a = Appointment::firstOrFail();
        $f = $this->fu->fresh();
        $this->assertSame(FollowUpStatus::Completed, $f->status);
        $this->assertSame($a->id, $f->appointment_id);

        $this->get("/follow-ups/{$this->fu->id}")->assertOk()->assertSee('Appointment');
        $this->get('/appointments/create?follow_up='.$this->fu->id)->assertDontSee('Booking from a follow-up');   // already done with
    }

    public function test_the_patient_picker_lists_everybody_without_typing_and_pages_through_them(): void
    {
        Patient::factory()->count(24)->sequence(fn ($s) => ['name' => 'Patient Number '.$s->index])->create();   // fixed names: random ones could contain "Asha"
        $r = $this->actingAs($this->admin)->getJson('/patients/search')->assertOk();
        $this->assertCount(20, $r->json('results'));
        $this->assertTrue($r->json('pagination.more'));
        $this->assertCount(5, $this->getJson('/patients/search?page=2')->json('results'));   // 25 patients in all
        $this->assertFalse($this->getJson('/patients/search?page=2')->json('pagination.more'));
        $this->assertCount(1, $this->getJson('/patients/search?q=Asha')->json('results'));       // typing still narrows it
    }

    public function test_time_and_date_fields_become_pickers_and_the_patient_picker_has_no_minimum(): void
    {
        $js = file_get_contents(public_path('js/app.js'));
        $this->assertStringContainsString('initTimePickers', $js);
        $this->assertStringContainsString('input[type=time]', $js);
        $this->assertStringContainsString('minimumInputLength: 0', $js);
        $this->assertStringNotContainsString('minimumInputLength: 2', $js);
    }

    public function test_booking_from_the_pop_up_answers_json_and_completes_the_follow_up(): void
    {
        $r = $this->actingAs($this->admin)->postJson('/appointments', ['patient_id' => $this->asha->id, 'doctor_id' => $this->rao->id, 'appointment_date' => today()->addDays(3)->toDateString(), 'appointment_time' => '11:00', 'duration_minutes' => 15, 'follow_up_id' => $this->fu->id])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertStringContainsString('Appointment booked', $r->json('message'));
        $this->assertSame(FollowUpStatus::Completed, $this->fu->fresh()->status);

        $this->postJson('/appointments', ['patient_id' => $this->asha->id])->assertStatus(422)->assertJsonValidationErrors(['doctor_id', 'appointment_date', 'appointment_time']);
    }

    public function test_pages_carry_the_booking_and_search_pop_ups_instead_of_navigating(): void
    {
        $this->actingAs($this->admin);
        $this->get("/follow-ups/{$this->fu->id}")->assertOk()->assertSee('id="bookApptModal"', false)->assertSee('id="globalSearchModal"', false)->assertSee('data-book-appt', false)->assertSee('id="globalSearchInput"', false);
        $this->get("/patients/{$this->asha->id}")->assertOk()->assertSee('data-book-appt', false);
        $this->get('/follow-ups')->assertOk()->assertSee('data-book-appt', false);
        $js = file_get_contents(public_path('js/app.js'));
        $this->assertStringContainsString('openBookAppointment', $js);
        $this->assertStringContainsString('openGlobalSearch', $js);
        $this->assertStringNotContainsString('globalPatientSearch', $js);
    }

    public function test_a_follow_up_can_be_set_from_the_pop_up(): void
    {
        $this->actingAs($this->admin)->get("/patients/{$this->asha->id}")->assertOk()->assertSee('id="followUpModal"', false)->assertSee('data-followup-new', false);
        $this->postJson('/follow-ups', ['patient_id' => $this->asha->id, 'doctor_id' => $this->rao->id, 'follow_up_date' => today()->addDays(7)->toDateString(), 'reason' => 'Review'])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('follow_ups', ['reason' => 'Review']);
        $this->postJson('/follow-ups', ['patient_id' => $this->asha->id])->assertStatus(422)->assertJsonValidationErrors(['doctor_id', 'follow_up_date', 'reason']);
    }

    public function test_visit_emi_and_enquiry_forms_open_in_pop_ups_and_save_as_json(): void
    {
        $this->actingAs($this->admin);
        $this->get("/patients/{$this->asha->id}")->assertOk()->assertSee('id="remoteModal"', false)->assertSee('data-modal-form', false);
        foreach (['/visits/create', '/emi-plans/create', '/enquiries/create', '/patients/create'] as $url) {
            $this->get($url.'?modal=1')->assertOk()->assertSee('data-modal-title', false)->assertDontSee('app-shell', false);
            $this->get($url)->assertOk()->assertSee('app-shell', false);
        }
        $this->postJson('/enquiries', ['name' => 'Ravi', 'phone' => '9876500123', 'source' => 'phone'])->assertOk()->assertJson(['success' => true]);
        $this->postJson('/patients', ['name' => 'Modal Pat', 'phone' => '9876500999', 'gender' => 'female', 'age' => 30, 'after' => 'bill'])->assertOk()->assertJson(['success' => true]);
        $this->postJson('/visits', [])->assertStatus(422);
        $this->postJson('/emi-plans', [])->assertStatus(422);
    }
}
