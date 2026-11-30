<?php

namespace Tests\Feature;

use App\Enums\ServiceCategory;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\CarePlan;
use App\Models\CarePlanItem;
use App\Models\Doctor;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Care plans: a procedure plan with an estimate for specialties without a dental-style chart. Billing is separate, once per line, and never a refund. */
class CarePlansTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $rita;

    private User $drUser;

    private User $otherDr;

    private Doctor $dr;

    private Patient $patient;

    private Service $cataract;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create()->assignRole('receptionist');
        $this->drUser = User::factory()->create()->assignRole('doctor');
        $this->otherDr = User::factory()->create()->assignRole('doctor');
        $this->dr = Doctor::factory()->create(['user_id' => $this->drUser->id]);
        $dr2 = Doctor::factory()->create(['user_id' => $this->otherDr->id]);
        $this->patient = Patient::factory()->create(['name' => 'Asha Verma']);
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->dr->id]);
        Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $dr2->id]);
        $this->actingAs($this->admin);
        $this->cataract = Service::create(['name' => 'Cataract surgery', 'category' => ServiceCategory::Procedure->value, 'default_price' => 25000, 'gst_percent' => 0, 'hsn_sac' => '9993', 'is_active' => true]);
    }

    private function url(string $path = '', ?Patient $p = null): string
    {
        return '/patients/'.($p ?? $this->patient)->id.'/care-plans'.$path;
    }

    private function make(?array $items = null, array $over = [], ?User $by = null)
    {
        $items ??= [['service_id' => $this->cataract->id, 'quantity' => 1], ['description' => 'Post-op check', 'unit_price' => '500', 'quantity' => 2]];

        return $this->actingAs($by ?? $this->drUser)->post($this->url(), $over + ['title' => 'Cataract, right eye', 'items' => $items]);
    }

    private function plan(): CarePlan
    {
        $this->make()->assertSessionHasNoErrors();

        return CarePlan::latest('id')->firstOrFail();
    }

    private function enableOnly(array $specialties): void
    {
        $org = Organization::query()->firstOrFail();
        DB::table('organization_specialties')->where('organization_id', $org->id)->delete();
        foreach ($specialties as $s) {
            DB::table('organization_specialties')->insert(['organization_id' => $org->id, 'specialty' => $s, 'is_enabled' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('organizations')->where('id', $org->id)->update(['specialty_state' => 'confirmed', 'primary_specialty' => $specialties[0]]);
        (new \ReflectionMethod(\App\Services\SpecialtyService::class, 'forget'))->invoke(app(\App\Services\SpecialtyService::class), Organization::query()->findOrFail($org->id));
    }

    // ─── permissions and access ───

    public function test_roles_get_exactly_the_care_plan_permissions_they_need(): void
    {
        $this->assertTrue($this->drUser->can('care_plans.view') && $this->drUser->can('care_plans.manage'));
        $this->assertFalse($this->drUser->can('care_plans.bill'));
        $this->assertTrue($this->rita->can('care_plans.view') && $this->rita->can('care_plans.bill'));
        $this->assertFalse($this->rita->can('care_plans.manage'));
        $this->assertTrue($this->admin->can('care_plans.manage'));
        foreach (['pharmacist', 'lab_technician'] as $role) {
            $this->assertFalse(User::factory()->create()->assignRole($role)->can('care_plans.view'), $role);
        }
    }

    public function test_only_people_with_the_permission_can_write_or_bill(): void
    {
        $this->make(null, [], $this->rita)->assertForbidden();
        $this->assertSame(0, CarePlan::count());
        $plan = $this->plan();
        $this->actingAs($this->drUser)->post($this->url("/{$plan->id}/bill"), ['items' => [$plan->items()->first()->id]])->assertForbidden();
        $this->actingAs($this->rita)->get($this->url("/{$plan->id}"))->assertOk()->assertDontSee('Mark done')->assertSee('Bill selected');
        $this->actingAs($this->rita)->post($this->url("/{$plan->id}/accept"))->assertForbidden();
    }

    public function test_a_doctor_cannot_reach_a_patient_they_do_not_treat(): void
    {
        $stranger = Patient::factory()->create();
        $this->actingAs($this->drUser)->get($this->url('', $stranger))->assertForbidden();
        $this->make(null, [], $this->drUser);   // own patient fine
        $this->actingAs($this->drUser)->post($this->url('', $stranger), ['title' => 'x', 'items' => [['description' => 'y', 'unit_price' => 1]]])->assertForbidden();
    }

    public function test_a_dental_only_clinic_does_not_have_care_plans_but_an_unconfirmed_or_mixed_clinic_does(): void
    {
        $this->actingAs($this->drUser)->get($this->url())->assertOk();   // not yet confirmed: nothing is hidden
        $this->enableOnly(['dental']);
        $this->actingAs($this->drUser)->get($this->url())->assertNotFound();
        $this->actingAs($this->drUser)->post($this->url(), ['title' => 'x', 'items' => [['description' => 'y', 'unit_price' => 1]]])->assertNotFound();
        $this->enableOnly(['dental', 'eye_care']);
        $this->actingAs($this->drUser)->get($this->url())->assertOk();
        $this->enableOnly(['eye_care']);
        $this->actingAs($this->drUser)->get($this->url())->assertOk();
    }

    // ─── writing a plan ───

    public function test_a_plan_copies_service_prices_and_never_bills(): void
    {
        $plan = $this->plan();
        $this->assertSame('proposed', $plan->status->value);
        $this->assertSame($this->dr->id, $plan->doctor_id);
        $this->assertSame(2, $plan->items()->count());
        $cat = $plan->items()->where('description', 'Cataract surgery')->firstOrFail();
        $this->assertSame('25000.00', (string) $cat->unit_price);
        $this->assertSame($this->cataract->id, $cat->service_id);
        $this->assertSame('9993', $cat->hsn_code);
        $this->assertSame('planned', $cat->status->value);
        $this->assertSame(0, Invoice::count());
        $this->assertSame(1, ActivityLog::where('subject_type', 'care_plan')->where('event', 'created')->count());

        $this->cataract->update(['default_price' => 99999]);
        $this->assertSame('25000.00', (string) $cat->fresh()->unit_price, 'a price change altered an earlier estimate');
        $totals = app(\App\Services\CarePlanService::class)->totals($plan->fresh('items'));
        $this->assertEqualsWithDelta(26000.0, $totals['estimate'], 0.001);   // 25,000 + 2 x 500
        $this->assertEqualsWithDelta(0.0, $totals['billed'], 0.001);
    }

    public function test_gst_is_included_in_the_estimate(): void
    {
        $taxed = Service::create(['name' => 'Laser', 'category' => 'procedure', 'default_price' => 1000, 'gst_percent' => 18, 'is_active' => true]);
        $this->make([['service_id' => $taxed->id, 'quantity' => 2]])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(2360.0, app(\App\Services\CarePlanService::class)->totals(CarePlan::firstOrFail()->load('items'))['estimate'], 0.001);
    }

    public function test_validation_refuses_bad_plans_and_creates_nothing(): void
    {
        $this->make([])->assertSessionHasErrors('items');
        $this->make([['description' => 'No price']])->assertSessionHasErrors('items');
        $this->make([['description' => 'Bad price', 'unit_price' => '-5']])->assertSessionHasErrors('items.0.unit_price');
        $this->make([['description' => 'Many', 'unit_price' => 10, 'quantity' => 5000]])->assertSessionHasErrors('items.0.quantity');
        $this->make([['service_id' => 99999]])->assertSessionHasErrors('items');
        $this->cataract->update(['is_active' => false]);
        $this->make([['service_id' => $this->cataract->id]])->assertSessionHasErrors('items');   // switched off
        $this->make(null, ['title' => ''])->assertSessionHasErrors('title');
        $this->make([[], ['description' => '   ']])->assertSessionHasErrors('items');   // blank rows are ignored, leaving nothing
        $this->assertSame(0, CarePlan::count());
        $this->make([['description' => 'Keep'  , 'unit_price' => 100], []])->assertSessionHasNoErrors();   // a blank row beside a real one is simply dropped
        $this->assertSame(1, CarePlan::firstOrFail()->items()->count());
    }

    // ─── status ───

    public function test_the_plan_moves_through_its_statuses_by_itself(): void
    {
        $plan = $this->plan();
        [$a, $b] = $plan->items()->orderBy('id')->get()->all();
        $this->actingAs($this->drUser)->post($this->url("/{$plan->id}/accept"))->assertSessionHasNoErrors();
        $this->assertSame('accepted', $plan->fresh()->status->value);
        $this->actingAs($this->drUser)->post($this->url("/{$plan->id}/accept"))->assertSessionHasErrors('plan');   // only once

        $this->actingAs($this->drUser)->post($this->url("/{$plan->id}/items/{$a->id}/done"))->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $plan->fresh()->status->value);
        $this->actingAs($this->drUser)->post($this->url("/{$plan->id}/items/{$a->id}/done"))->assertSessionHasErrors('item');   // already done
        $this->actingAs($this->drUser)->post($this->url("/{$plan->id}/items/{$b->id}/done"), ['done_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('completed', $plan->fresh()->status->value);
        $this->actingAs($this->drUser)->get($this->url("/{$plan->id}/edit"))->assertRedirect();   // a completed plan is not edited
        $this->actingAs($this->drUser)->put($this->url("/{$plan->id}"), ['title' => 'x', 'items' => [['id' => $a->id]]])->assertSessionHasErrors('plan');
        $this->actingAs($this->drUser)->post($this->url("/{$plan->id}/items/{$b->id}/done"), ['done_on' => today()->addDay()->toDateString()])->assertSessionHasErrors('done_on');
    }

    // ─── changing a plan ───

    public function test_unbilled_lines_can_be_changed_added_and_removed_but_billed_lines_are_locked(): void
    {
        $plan = $this->plan();
        [$a, $b] = $plan->items()->orderBy('id')->get()->all();
        $this->actingAs($this->rita)->post($this->url("/{$plan->id}/bill"), ['items' => [$a->id]])->assertSessionHasNoErrors();   // the surgery is billed

        // price/quantity of a billed line cannot be changed; an unbilled line can; a new one can be added
        $this->actingAs($this->drUser)->put($this->url("/{$plan->id}"), ['title' => 'Cataract, right eye (revised)', 'items' => [
            ['id' => $a->id, 'service_id' => $this->cataract->id, 'description' => 'Cataract surgery', 'quantity' => 3, 'unit_price' => 1],
            ['id' => $b->id, 'description' => 'Post-op check', 'quantity' => 4, 'unit_price' => '600'],
            ['description' => 'Dressing', 'unit_price' => '150'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame('25000.00', (string) $a->fresh()->unit_price);
        $this->assertSame(1, $a->fresh()->quantity);
        $this->assertSame(4, $b->fresh()->quantity);
        $this->assertSame('600.00', (string) $b->fresh()->unit_price);
        $this->assertSame(3, $plan->items()->count());
        $this->assertSame('Cataract, right eye (revised)', $plan->fresh()->title);

        // removing a billed line is refused; removing an unbilled one works
        $this->actingAs($this->drUser)->put($this->url("/{$plan->id}"), ['title' => 'x', 'items' => [['id' => $b->id, 'description' => 'Post-op check', 'unit_price' => '600']]])->assertSessionHasErrors('items');
        $this->assertSame(3, $plan->items()->count());
        $this->actingAs($this->drUser)->put($this->url("/{$plan->id}"), ['title' => 'x', 'items' => [['id' => $a->id, 'description' => 'Cataract surgery', 'unit_price' => 25000]]])->assertSessionHasNoErrors();
        $this->assertSame([$a->id], $plan->items()->pluck('id')->all());
    }

    public function test_a_line_from_another_plan_cannot_be_smuggled_in(): void
    {
        $plan = $this->plan();
        $this->make([['description' => 'Other', 'unit_price' => 5]]);
        $foreign = CarePlan::latest('id')->firstOrFail()->items()->firstOrFail();
        $this->actingAs($this->drUser)->put($this->url("/{$plan->id}"), ['title' => 'x', 'items' => [['id' => $foreign->id, 'description' => 'Hijack', 'unit_price' => 1]]])->assertSessionHasErrors('items');
        $this->assertSame('Other', $foreign->fresh()->description);
    }

    // ─── cancelling ───

    public function test_cancelling_lines_and_plans_follows_the_billing_rules(): void
    {
        $plan = $this->plan();
        [$a, $b] = $plan->items()->orderBy('id')->get()->all();
        $this->actingAs($this->drUser)->post($this->url("/{$plan->id}/items/{$b->id}/cancel"))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $b->fresh()->status->value);
        $this->actingAs($this->drUser)->post($this->url("/{$plan->id}/items/{$b->id}/cancel"))->assertSessionHasErrors('item');

        $this->actingAs($this->rita)->post($this->url("/{$plan->id}/bill"), ['items' => [$a->id]])->assertSessionHasNoErrors();
        $this->actingAs($this->drUser)->post($this->url("/{$plan->id}/items/{$a->id}/cancel"))->assertSessionHasErrors('item');   // billed
        $this->actingAs($this->drUser)->post($this->url("/{$plan->id}/cancel"), ['reason' => 'Changed mind'])->assertSessionHasErrors('plan');   // part billed
        $this->assertSame('proposed', $plan->fresh()->status->value);

        $other = $this->plan();
        $this->actingAs($this->drUser)->post($this->url("/{$other->id}/cancel"), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->drUser)->post($this->url("/{$other->id}/cancel"), ['reason' => 'Patient declined'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $other->fresh()->status->value);
        $this->assertSame(0, $other->items()->where('status', 'planned')->count());
        $this->actingAs($this->rita)->post($this->url("/{$other->id}/bill"), ['items' => [$other->items()->first()->id]])->assertSessionHasErrors('items');
    }

    // ─── billing ───

    public function test_billing_is_a_separate_step_once_per_line_on_one_marked_invoice(): void
    {
        $services = Service::count();
        $plan = $this->plan();
        [$a, $b] = $plan->items()->orderBy('id')->get()->all();
        $this->assertSame(0, Invoice::count());

        $this->actingAs($this->rita)->post($this->url("/{$plan->id}/bill"), ['items' => [$a->id, $b->id], 'pay_amount' => 5000, 'pay_mode' => 'cash'])->assertSessionHasNoErrors();
        $inv = Invoice::firstOrFail();
        $this->assertSame('care_plan', $inv->source);
        $this->assertSame($this->patient->id, $inv->patient_id);
        $this->assertSame(2, $inv->items()->count());
        $this->assertEqualsWithDelta(26000.0, (float) $inv->grand_total, 0.001);
        $this->assertEqualsWithDelta(5000.0, (float) $inv->paid_amount, 0.001);
        $line = $inv->items()->where('care_plan_item_id', $a->id)->firstOrFail();
        $this->assertSame('Cataract surgery', $line->description);
        $this->assertSame('9993', $line->hsn_sac);
        $free = $inv->items()->where('care_plan_item_id', $b->id)->firstOrFail();   // a typed line has no service at all
        $this->assertNull($free->service_id);
        $this->assertSame($services, Service::count(), 'billing created a hidden service');
        $this->assertSame(1, ActivityLog::where('subject_type', 'care_plan')->where('event', 'billed')->count());

        $this->actingAs($this->rita)->post($this->url("/{$plan->id}/bill"), ['items' => [$a->id]])->assertSessionHasErrors('items');
        $this->assertSame(1, Invoice::count());
        $this->actingAs($this->rita)->get($this->url("/{$plan->id}"))->assertOk()->assertSee($inv->invoice_number)->assertDontSee('Bill selected');
    }

    public function test_a_cancelled_line_and_a_foreign_line_cannot_be_billed_and_a_batch_is_all_or_nothing(): void
    {
        $plan = $this->plan();
        [$a, $b] = $plan->items()->orderBy('id')->get()->all();
        $this->actingAs($this->drUser)->post($this->url("/{$plan->id}/items/{$b->id}/cancel"));
        $this->actingAs($this->rita)->post($this->url("/{$plan->id}/bill"), ['items' => [$a->id, $b->id]])->assertSessionHasErrors('items');
        $this->assertSame(0, Invoice::count());
        $this->actingAs($this->rita)->post($this->url("/{$plan->id}/bill"), ['items' => [999999]])->assertSessionHasErrors('items');
        $this->actingAs($this->rita)->post($this->url("/{$plan->id}/bill"), ['items' => []])->assertSessionHasErrors('items');
    }

    public function test_the_database_refuses_a_line_billed_twice(): void
    {
        $plan = $this->plan();
        $a = $plan->items()->orderBy('id')->firstOrFail();
        $this->actingAs($this->rita)->post($this->url("/{$plan->id}/bill"), ['items' => [$a->id]])->assertSessionHasNoErrors();
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('invoice_items')->insert(['invoice_id' => Invoice::firstOrFail()->id, 'care_plan_item_id' => $a->id, 'description' => 'dup', 'quantity' => 1, 'unit_price' => 1, 'list_price' => 1, 'line_total' => 1]);
    }

    public function test_payment_while_billing_needs_the_collect_permission(): void
    {
        $plan = $this->plan();
        $a = $plan->items()->orderBy('id')->firstOrFail();
        $role = \Spatie\Permission\Models\Role::create(['name' => 'plan_biller', 'guard_name' => 'web']);
        $role->givePermissionTo(['patients.view', 'care_plans.view', 'care_plans.bill', 'invoices.view']);
        $u = User::factory()->create()->assignRole($role);
        $this->actingAs($u)->post($this->url("/{$plan->id}/bill"), ['items' => [$a->id], 'pay_amount' => 100, 'pay_mode' => 'cash'])->assertSessionHasErrors('pay_amount');
        $this->assertSame(0, Invoice::count());
        $this->actingAs($u)->post($this->url("/{$plan->id}/bill"), ['items' => [$a->id]])->assertSessionHasNoErrors();
        $this->assertSame(1, Invoice::count());
    }

    // ─── screens, history, isolation ───

    public function test_the_list_detail_print_and_timeline_work(): void
    {
        $plan = $this->plan();
        $this->actingAs($this->drUser)->get($this->url())->assertOk()->assertSee('Cataract, right eye')->assertSee('Estimate');
        $this->actingAs($this->drUser)->get($this->url('/create'))->assertOk()->assertSee('Add a procedure');
        $this->actingAs($this->drUser)->get($this->url("/{$plan->id}/edit"))->assertOk()->assertSee('Cataract surgery');
        $this->actingAs($this->drUser)->get($this->url("/{$plan->id}"))->assertOk()->assertSee('Mark done')->assertSee('Patient accepted this plan');
        $this->actingAs($this->drUser)->get($this->url("/{$plan->id}/print"))->assertOk()->assertSee('TREATMENT ESTIMATE')->assertSee('Cataract surgery')->assertSee('not a bill');
        $this->actingAs($this->admin)->get("/patients/{$this->patient->id}")->assertOk()->assertSee('Care plan: Cataract, right eye')->assertSee('Care plans');
    }

    public function test_another_clinic_and_another_branch_reach_nothing(): void
    {
        $plan = $this->plan();
        $item = $plan->items()->firstOrFail();
        $b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $branchB->organization_id = $b->id;
        $branchB->save();
        $adminB = User::factory()->create(['organization_id' => $b->id])->assignRole('admin');
        $adminB->branches()->attach($branchB->id);
        foreach (["", "/{$plan->id}", "/{$plan->id}/edit", "/{$plan->id}/print"] as $path) {
            $this->actingAs($adminB)->get($this->url($path))->assertNotFound();
        }
        $this->actingAs($adminB)->post($this->url("/{$plan->id}/items/{$item->id}/done"))->assertNotFound();
        $this->actingAs($adminB)->post($this->url("/{$plan->id}/bill"), ['items' => [$item->id]])->assertNotFound();
        $this->assertSame('planned', $item->fresh()->status->value);
        $this->assertSame(0, Invoice::count());

        // a plan belongs to its patient: another patient's URL never shows it
        $other = Patient::factory()->create();
        $this->actingAs($this->admin)->get($this->url("/{$plan->id}", $other))->assertNotFound();

        $north = Branch::create(['name' => 'North', 'code' => 'NOR', 'is_active' => true]);
        $this->actingAs($this->admin)->withSession(['branch_id' => $north->id]);
        $this->assertContains($this->get($this->url("/{$plan->id}"))->status(), [403, 404]);
    }
}
