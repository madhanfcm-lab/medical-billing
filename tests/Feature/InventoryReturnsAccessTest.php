<?php

namespace Tests\Feature;

use App\Http\Middleware\ResolveBranch;
use App\Models\Branch;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryPurchase;
use App\Models\InventoryPurchaseReturn;
use App\Models\InventoryStock;
use App\Models\InventorySupplier;
use App\Models\Organization;
use App\Models\User;
use App\Services\InventoryPurchaseService;
use App\Services\InventoryStockService;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CallsDataTables;
use Tests\TestCase;

/** Purchase returns and usage reversals through the screens: permissions per role, validation, and clinic and branch isolation. */
class InventoryReturnsAccessTest extends TestCase
{
    use CallsDataTables, RefreshDatabase;

    private Branch $main;

    private Branch $north;

    private Branch $branchB;

    private Organization $orgB;

    private User $admin;

    private User $rita;

    private User $doctor;

    private User $adminB;

    private InventoryItem $gloves;

    private InventoryPurchase $purchase;

    private InventoryPurchase $northPurchase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->main = Branch::main();
        $this->north = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'is_active' => true]);
        $this->orgB = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $this->branchB = new Branch(['name' => 'Beta Main', 'code' => 'BM', 'is_active' => true]);
        $this->branchB->organization_id = $this->orgB->id;
        $this->branchB->save();

        $this->admin = User::factory()->create(['name' => 'Admin'])->assignRole('admin');
        $this->rita = User::factory()->create(['name' => 'Rita'])->assignRole('receptionist');   // main branch only
        $this->doctor = User::factory()->create(['name' => 'Dr Rao'])->assignRole('doctor');
        $this->adminB = User::factory()->create(['name' => 'Admin B', 'organization_id' => $this->orgB->id])->assignRole('admin');
        $this->adminB->branches()->attach($this->branchB->id);

        $this->actingAs($this->admin);
        $supplier = InventorySupplier::create(['name' => 'Dental Depot', 'is_active' => true]);
        $this->gloves = InventoryItem::create(['sku' => 'GLV-M', 'name' => 'Gloves M', 'unit' => 'box', 'min_stock' => 0, 'cost_price' => 100, 'is_active' => true]);
        $make = fn (Branch $b, string $cost) => app(InventoryPurchaseService::class)->create([
            'supplier_id' => $supplier->id, 'purchase_date' => today()->toDateString(),
            'lines' => [['item_id' => $this->gloves->id, 'quantity' => '10', 'unit_cost' => $cost]],
        ], true, $b->id);
        $this->purchase = $make($this->main, '100');
        $this->northPurchase = $make($this->north, '110');
        auth()->logout();
    }

    private function payload(?InventoryPurchase $purchase = null, string $qty = '4', array $over = []): array
    {
        $purchase ??= $this->purchase;

        return $over + ['return_date' => today()->toDateString(), 'reason' => 'Damaged on arrival', 'credit_note_no' => 'CN-7',
            'lines' => [['purchase_item_id' => $purchase->items->first()->id, 'quantity' => $qty]]];
    }

    private function inB(callable $do): mixed
    {
        $current = app(CurrentBranch::class);
        $current->set($this->branchB, $this->branchB);
        try {
            return $do();
        } finally {
            $current->clear();
        }
    }

    private function stockOf(Branch $b): string
    {
        return InventoryStock::withoutGlobalScopes()->where('item_id', $this->gloves->id)->where('branch_id', $b->id)->value('quantity');
    }

    // --- permissions -------------------------------------------------------------------

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/inventory/returns')->assertRedirect('/login');
        $this->get("/inventory/purchases/{$this->purchase->id}/returns/create")->assertRedirect('/login');
        $this->post("/inventory/purchases/{$this->purchase->id}/returns", [])->assertRedirect('/login');
        $this->post('/inventory/movements/1/reverse', [])->assertRedirect('/login');
    }

    public function test_permission_matrix_per_role(): void
    {
        $create = "/inventory/purchases/{$this->purchase->id}/returns/create";
        foreach ([$this->admin, $this->rita, $this->doctor] as $user) {
            $this->actingAs($user)->get('/inventory/returns')->assertOk();   // inventory.view
        }
        foreach ([$this->admin, $this->rita] as $user) {
            $this->actingAs($user)->get($create)->assertOk()->assertSee('Quantities to return');   // inventory.manage
        }
        $this->actingAs($this->doctor)->get($create)->assertForbidden();
        $this->actingAs($this->doctor)->post("/inventory/purchases/{$this->purchase->id}/returns", $this->payload())->assertForbidden();
        $this->assertSame(0, InventoryPurchaseReturn::withoutGlobalScopes()->count());
    }

    public function test_the_return_button_follows_the_permission_and_the_purchase_status(): void
    {
        $url = "/inventory/purchases/{$this->purchase->id}";
        $this->actingAs($this->rita)->get($url)->assertOk()->assertSee('Return goods');
        $this->actingAs($this->doctor)->get($url)->assertOk()->assertDontSee('Return goods');
    }

    // --- the flow --------------------------------------------------------------------------

    public function test_a_receptionist_returns_goods_and_the_screens_show_it(): void
    {
        $response = $this->actingAs($this->rita)->post("/inventory/purchases/{$this->purchase->id}/returns", $this->payload());
        $return = InventoryPurchaseReturn::withoutGlobalScopes()->sole();
        $response->assertRedirect(route('inventory.returns.show', $return));
        $this->assertSame('6.000', $this->stockOf($this->main));
        $this->assertSame('10.000', $this->stockOf($this->north), 'another branch is untouched');
        $this->assertSame('CN-7', $return->credit_note_no);
        $this->assertSame($this->rita->id, $return->created_by);

        $this->actingAs($this->rita)->get(route('inventory.returns.show', $return))->assertOk()->assertSee($return->return_number)->assertSee('Gloves M')->assertSee('Damaged on arrival');
        $this->actingAs($this->doctor)->get(route('inventory.returns.show', $return))->assertOk();
        $this->actingAs($this->rita)->get("/inventory/purchases/{$this->purchase->id}")->assertSee($return->return_number);

        $cols = ['return_number', 'return_date', 'purchase', 'supplier', 'credit_value', 'price_difference'];
        $this->dt('/inventory/returns', $cols, 'Depot', notSearchable: ['return_date', 'credit_value', 'price_difference'])->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->dt('/inventory/returns', $cols, 'nothing-like-this', notSearchable: ['return_date', 'credit_value', 'price_difference'])->assertJsonPath('recordsFiltered', 0);

        // the movement history shows it
        $this->dt('/inventory/movements', ['occurred_on', 'item', 'type', 'quantity', 'balance_after', 'value_change', 'batch', 'reason', 'user'], 'Return', notSearchable: ['occurred_on', 'type', 'quantity', 'balance_after', 'value_change', 'batch', 'user'])
            ->assertOk()->assertJsonPath('recordsFiltered', 1);
    }

    public function test_validation_and_service_refusals_come_back_as_errors_and_change_nothing(): void
    {
        $url = "/inventory/purchases/{$this->purchase->id}/returns";
        $this->actingAs($this->rita)->post($url, $this->payload(over: ['reason' => '']))->assertSessionHasErrors('reason');
        $this->actingAs($this->rita)->post($url, $this->payload(over: ['return_date' => today()->addDay()->toDateString()]))->assertSessionHasErrors('return_date');
        $this->actingAs($this->rita)->post($url, $this->payload(qty: '0'))->assertSessionHasErrors('lines');
        $this->actingAs($this->rita)->post($url, $this->payload(qty: '1.0005'))->assertSessionHasErrors('lines.0.quantity');
        $this->actingAs($this->rita)->post($url, ['return_date' => today()->toDateString(), 'reason' => 'x1x'])->assertSessionHasErrors('lines');
        $this->actingAs($this->rita)->post($url, $this->payload(qty: '11'))->assertSessionHasErrors('stock');   // more than the line delivered
        $this->actingAs($this->rita)->post($url, $this->payload(qty: '10'))->assertRedirect();                   // all of it can go
        $this->actingAs($this->rita)->post($url, $this->payload(qty: '1'))->assertSessionHasErrors('stock');    // and nothing is left to return
        $this->assertSame(1, InventoryPurchaseReturn::withoutGlobalScopes()->count());
        $this->assertSame('0.000', $this->stockOf($this->main));
    }

    public function test_a_line_that_is_not_on_the_purchase_is_refused(): void
    {
        $foreign = $this->northPurchase->items->first()->id;
        $payload = $this->payload(over: ['lines' => [['purchase_item_id' => $foreign, 'quantity' => '1']]]);
        $this->actingAs($this->rita)->post("/inventory/purchases/{$this->purchase->id}/returns", $payload)->assertSessionHasErrors('stock');
        $this->assertSame('10.000', $this->stockOf($this->north));
        $this->assertSame('10.000', $this->stockOf($this->main));
    }

    // --- usage reversal ---------------------------------------------------------------------

    public function test_usage_reversal_needs_the_adjust_permission_and_works_once(): void
    {
        $this->actingAs($this->admin);
        $usage = app(InventoryStockService::class)->usage([['item_id' => $this->gloves->id, 'quantity' => '3']], today()->toDateString(), null, $this->main->id)->sole();
        $url = "/inventory/movements/{$usage->id}/reverse";

        $this->actingAs($this->rita)->post($url, ['reason' => 'Wrong chair'])->assertForbidden();
        $this->actingAs($this->doctor)->post($url, ['reason' => 'Wrong chair'])->assertForbidden();
        $this->assertSame('7.000', $this->stockOf($this->main));

        $this->actingAs($this->admin)->post($url, ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post($url, ['reason' => 'Wrong chair'])->assertRedirect(route('inventory.movements.index'));
        $this->assertSame('10.000', $this->stockOf($this->main));
        $this->actingAs($this->admin)->post($url, ['reason' => 'Again'])->assertSessionHasErrors('stock');
        $this->assertSame('10.000', $this->stockOf($this->main));

        $cols = ['occurred_on', 'item', 'type', 'quantity', 'balance_after', 'value_change', 'batch', 'reason', 'user', 'actions'];
        $rows = $this->dt('/inventory/movements', $cols, '', notSearchable: ['occurred_on', 'type', 'quantity', 'balance_after', 'value_change', 'batch', 'user', 'actions'])->assertOk()->json('data');
        $actions = collect($rows)->pluck('actions')->implode(' ');
        $this->assertStringContainsString('Reversed', $actions);
        $this->assertStringContainsString('Reversal', $actions);
    }

    public function test_the_reverse_button_is_offered_only_for_an_unreversed_usage_to_people_who_may_adjust(): void
    {
        $this->actingAs($this->admin);
        app(InventoryStockService::class)->usage([['item_id' => $this->gloves->id, 'quantity' => '3']], today()->toDateString(), null, $this->main->id);
        $cols = ['occurred_on', 'item', 'type', 'quantity', 'balance_after', 'value_change', 'batch', 'reason', 'user', 'actions'];
        $ns = ['occurred_on', 'type', 'quantity', 'balance_after', 'value_change', 'batch', 'user', 'actions'];

        $this->assertStringContainsString('js-reverse-usage', collect($this->dt('/inventory/movements', $cols, '', notSearchable: $ns)->json('data'))->pluck('actions')->implode(' '));
        $this->actingAs($this->rita);
        $this->assertStringNotContainsString('js-reverse-usage', collect($this->dt('/inventory/movements', $cols, '', notSearchable: $ns)->json('data'))->pluck('actions')->implode(' '));
        $this->get('/inventory/movements')->assertOk()->assertDontSee('id="reverseUsage"', false);
        $this->actingAs($this->admin)->get('/inventory/movements')->assertOk()->assertSee('id="reverseUsage"', false);
    }

    // --- isolation ------------------------------------------------------------------------

    public function test_another_clinic_cannot_see_return_or_reverse_anything_of_this_clinic(): void
    {
        $this->actingAs($this->rita)->post("/inventory/purchases/{$this->purchase->id}/returns", $this->payload())->assertRedirect();
        $return = InventoryPurchaseReturn::withoutGlobalScopes()->sole();
        $usage = InventoryMovement::withoutGlobalScopes()->where('type', 'purchase_return')->sole();

        $this->actingAs($this->adminB);
        $this->get(route('inventory.returns.show', $return))->assertNotFound();
        $this->get("/inventory/purchases/{$this->purchase->id}/returns/create")->assertNotFound();
        $this->post("/inventory/purchases/{$this->purchase->id}/returns", $this->payload())->assertNotFound();
        $this->post("/inventory/movements/{$usage->id}/reverse", ['reason' => 'sabotage'])->assertNotFound();
        $this->dt('/inventory/returns', ['return_number', 'return_date', 'purchase', 'supplier', 'credit_value', 'price_difference'], notSearchable: ['return_date', 'credit_value', 'price_difference'])
            ->assertOk()->assertJsonPath('recordsTotal', 0);
        $this->assertSame(1, InventoryPurchaseReturn::withoutGlobalScopes()->count());
        $this->assertSame('6.000', $this->stockOf($this->main));
    }

    public function test_a_person_who_cannot_work_in_a_branch_cannot_return_its_goods(): void
    {
        // Rita works in the main branch only: North's purchase and its return are out of reach
        $this->actingAs($this->rita)->get("/inventory/purchases/{$this->northPurchase->id}/returns/create")->assertNotFound();
        $this->actingAs($this->rita)->post("/inventory/purchases/{$this->northPurchase->id}/returns", $this->payload($this->northPurchase))->assertNotFound();
        $this->assertSame('10.000', $this->stockOf($this->north));

        $this->actingAs($this->admin)->withSession([ResolveBranch::SESSION_KEY => $this->north->id])
            ->post("/inventory/purchases/{$this->northPurchase->id}/returns", $this->payload($this->northPurchase))->assertRedirect();
        $return = InventoryPurchaseReturn::withoutGlobalScopes()->where('branch_id', $this->north->id)->sole();
        $this->assertSame('6.000', $this->stockOf($this->north));
        $this->actingAs($this->rita)->get(route('inventory.returns.show', $return))->assertNotFound();
        $this->dt('/inventory/returns', ['return_number', 'return_date', 'purchase', 'supplier', 'credit_value', 'price_difference'], notSearchable: ['return_date', 'credit_value', 'price_difference'])
            ->assertJsonPath('recordsTotal', 0);

        // the policy itself also refuses a branch the person cannot use, even if a route let them in
        $this->assertFalse($this->rita->can('create', [InventoryPurchaseReturn::class, $this->northPurchase]));
        $this->assertTrue($this->rita->can('create', [InventoryPurchaseReturn::class, $this->purchase]));
        $this->assertFalse($this->doctor->can('create', [InventoryPurchaseReturn::class, $this->purchase]));
        $this->assertFalse($this->adminB->can('create', [InventoryPurchaseReturn::class, $this->purchase]));
        $this->assertFalse($this->adminB->can('view', $return));
    }

    public function test_the_clinic_b_figures_and_items_stay_separate_from_clinic_a_returns(): void
    {
        $this->inB(function () {
            $supplier = InventorySupplier::create(['name' => 'Beta depot', 'is_active' => true]);
            $item = InventoryItem::create(['sku' => 'GLV-M', 'name' => 'Beta gloves', 'unit' => 'box', 'cost_price' => 1, 'is_active' => true]);
            $purchase = app(InventoryPurchaseService::class)->create(['supplier_id' => $supplier->id, 'purchase_date' => today()->toDateString(), 'lines' => [['item_id' => $item->id, 'quantity' => '5', 'unit_cost' => '2']]], true, $this->branchB->id);
            $this->actingAs($this->adminB);
            $this->post("/inventory/purchases/{$purchase->id}/returns", $this->payload($purchase, '2'))->assertRedirect();
        });
        $this->assertSame(1, InventoryPurchaseReturn::withoutGlobalScopes()->where('organization_id', $this->orgB->id)->count());
        $this->actingAs($this->admin)->get('/inventory/returns')->assertOk();
        $this->dt('/inventory/returns', ['return_number', 'return_date', 'purchase', 'supplier', 'credit_value', 'price_difference'], notSearchable: ['return_date', 'credit_value', 'price_difference'])->assertJsonPath('recordsTotal', 0);
    }
}
