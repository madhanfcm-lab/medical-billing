<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Models\Branch;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryPurchase;
use App\Models\InventoryStock;
use App\Models\InventorySupplier;
use App\Models\InventoryTransfer;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Reports\ReportRegistry;
use App\Services\InventoryPurchaseService;
use App\Services\InventoryStockService;
use App\Services\InventoryTransferService;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CallsDataTables;
use Tests\TestCase;

/** The inventory screens end to end: forms, permissions, and that one clinic or branch never reaches another's stock. */
class InventoryAccessTest extends TestCase
{
    use CallsDataTables, RefreshDatabase;

    private Branch $main;

    private Branch $north;

    private Organization $orgB;

    private Branch $branchB;

    private User $admin;

    private User $rita;

    private User $doctor;

    private User $adminB;

    private InventoryItem $gloves;

    private InventorySupplier $supplier;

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
        $this->supplier = InventorySupplier::create(['name' => 'Dental Depot', 'is_active' => true]);
        $this->gloves = InventoryItem::create(['sku' => 'GLV-M', 'name' => 'Gloves M', 'unit' => 'box', 'min_stock' => 5, 'cost_price' => 100, 'is_active' => true]);
        $this->receive($this->gloves, '10', '100');
        auth()->logout();
    }

    private function receive(InventoryItem $item, string $qty, string $cost, ?Branch $branch = null)
    {
        return app(InventoryPurchaseService::class)->create([
            'supplier_id' => $this->supplier->id, 'purchase_date' => today()->toDateString(),
            'lines' => [['item_id' => $item->id, 'quantity' => $qty, 'unit_cost' => $cost]],
        ], true, ($branch ?? $this->main)->id);
    }

    /** Make something as clinic B (its own scopes), then leave. */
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

    // --- permissions ------------------------------------------------------------------

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/inventory')->assertRedirect('/login');
        $this->get('/inventory/items')->assertRedirect('/login');
        $this->post('/inventory/usage', [])->assertRedirect('/login');
    }

    public function test_permission_matrix_per_role(): void
    {
        $viewOnly = ['/inventory', '/inventory/items', '/inventory/alerts', '/inventory/valuation', '/inventory/movements', '/inventory/purchases', '/inventory/transfers'];
        $manage = ['/inventory/items/create', '/inventory/categories', '/inventory/categories/create', '/inventory/purchases/create', '/inventory/usage', '/inventory/transfers/create'];
        $adjust = ['/inventory/adjustments/create', '/inventory/settings'];
        $suppliers = ['/inventory/suppliers', '/inventory/suppliers/create'];

        foreach ([...$viewOnly, ...$manage, ...$adjust, ...$suppliers] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
        foreach ([...$viewOnly, ...$manage] as $url) {
            $this->actingAs($this->rita)->get($url)->assertOk();
        }
        foreach ([...$adjust, ...$suppliers] as $url) {
            $this->actingAs($this->rita)->get($url)->assertForbidden();
        }
        foreach ($viewOnly as $url) {
            $this->actingAs($this->doctor)->get($url)->assertOk();
        }
        foreach ([...$manage, ...$adjust, ...$suppliers] as $url) {
            $this->actingAs($this->doctor)->get($url)->assertForbidden();
        }
    }

    public function test_writes_are_blocked_without_the_permission(): void
    {
        $usage = ['date' => today()->toDateString(), 'lines' => [['item_id' => $this->gloves->id, 'quantity' => 1]]];
        $this->actingAs($this->doctor)->post('/inventory/usage', $usage)->assertForbidden();
        $this->actingAs($this->rita)->post('/inventory/adjustments', ['type' => 'damaged', 'item_id' => $this->gloves->id, 'quantity' => 1, 'reason' => 'x1x', 'date' => today()->toDateString()])->assertForbidden();
        $this->actingAs($this->rita)->put('/inventory/settings', ['allow_negative' => 1, 'expiry_days' => 30])->assertForbidden();
        $this->actingAs($this->rita)->post('/inventory/suppliers', ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->doctor)->delete("/inventory/items/{$this->gloves->id}")->assertForbidden();
        $this->assertSame('10.000', InventoryStock::withoutGlobalScopes()->value('quantity'));
    }

    // --- the happy paths through the real forms ---------------------------------------

    public function test_full_flow_supplier_category_item_purchase_usage_adjustment_transfer(): void
    {
        $this->actingAs($this->admin);

        $this->post('/inventory/suppliers', ['name' => 'MedLine', 'phone' => '9811122233', 'gstin' => '33ABCDE1234F1Z5', 'is_active' => 1])->assertSessionHasNoErrors()->assertRedirect('/inventory/suppliers');
        $this->post('/inventory/categories', ['name' => 'Dental materials', 'is_active' => 1])->assertSessionHasNoErrors();
        $cat = InventoryCategory::where('name', 'Dental materials')->firstOrFail();
        $this->post('/inventory/items', ['sku' => ' comp-a2 ', 'name' => 'Composite A2', 'category_id' => $cat->id, 'unit' => 'syringe', 'min_stock' => '3', 'cost_price' => '450.50',
            'track_batches' => 1, 'track_expiry' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
        $item = InventoryItem::where('sku', 'COMP-A2')->firstOrFail();      // trimmed and upper-cased
        $this->assertTrue($item->track_batches && $item->track_expiry);
        $this->assertNotNull($item->created_by);

        $supplier = InventorySupplier::where('name', 'MedLine')->firstOrFail();
        $this->post('/inventory/purchases', [
            'supplier_id' => $supplier->id, 'purchase_date' => today()->toDateString(), 'supplier_invoice_no' => 'MI-77', 'tax_amount' => '81.09', 'receive_now' => 1,
            'lines' => [['item_id' => $item->id, 'quantity' => '6', 'unit_cost' => '450.50', 'batch_no' => 'LOT1', 'expiry_date' => today()->addYear()->toDateString()]],
        ])->assertSessionHasNoErrors();
        $purchase = InventoryPurchase::latest('id')->firstOrFail();
        $this->assertSame('2703.00', $purchase->subtotal);
        $this->assertSame('2784.09', $purchase->total_amount);
        $this->assertSame('received', $purchase->status->value);
        $this->get("/inventory/purchases/{$purchase->id}")->assertOk()->assertSee('PUR-')->assertSee('LOT1');
        $this->assertSame('6.000', InventoryStock::where('item_id', $item->id)->value('quantity'));

        $this->post('/inventory/usage', ['date' => today()->toDateString(), 'notes' => 'RCT chair 2', 'lines' => [['item_id' => $item->id, 'quantity' => '1.5'], ['item_id' => '', 'quantity' => '']]])->assertSessionHasNoErrors();
        $this->assertSame('4.500', InventoryStock::where('item_id', $item->id)->value('quantity'));

        $this->post('/inventory/adjustments', ['type' => 'damaged', 'item_id' => $item->id, 'quantity' => '0.5', 'reason' => 'Dropped syringe', 'date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('4.000', InventoryStock::where('item_id', $item->id)->value('quantity'));

        $this->post('/inventory/transfers', ['from_branch_id' => $this->main->id, 'to_branch_id' => $this->north->id, 'transfer_date' => today()->toDateString(), 'lines' => [['item_id' => $item->id, 'quantity' => '2']]])->assertSessionHasNoErrors();
        $transfer = InventoryTransfer::firstOrFail();
        $this->get("/inventory/transfers/{$transfer->id}")->assertOk()->assertSee('Composite A2')->assertSee('North Branch');
        $this->assertSame('2.000', InventoryStock::withoutGlobalScopes()->where('item_id', $item->id)->where('branch_id', $this->north->id)->value('quantity'));

        $this->put('/inventory/settings', ['allow_negative' => 1, 'expiry_days' => 45])->assertSessionHasNoErrors();
        $this->get('/inventory/settings')->assertOk()->assertSee('45');
    }

    public function test_every_screen_renders_with_real_data(): void
    {
        $this->actingAs($this->admin);
        $this->get('/inventory')->assertOk()->assertSee('Stock overview')->assertSee('Gloves M');   // gloves are at 10, so not low; the latest movement shows
        $this->get('/inventory/items')->assertOk();
        $this->get("/inventory/items/{$this->gloves->id}")->assertOk()->assertSee('GLV-M')->assertSee('Stock by branch');
        $this->get("/inventory/items/{$this->gloves->id}/edit")->assertOk()->assertSee('these two settings are fixed');
        $this->get('/inventory/alerts')->assertOk();
        $this->get('/inventory/valuation')->assertOk()->assertSee('1,000.00')->assertSee('moving weighted average');
        $this->get('/inventory/movements')->assertOk();
        $this->get('/inventory/purchases')->assertOk();
        $this->get('/inventory/purchases/create')->assertOk()->assertSee('Dental Depot')->assertSee('Gloves M');
        $this->get('/inventory/usage')->assertOk()->assertSee('Gloves M');
        $this->get('/inventory/adjustments/create?item='.$this->gloves->id)->assertOk();
        $this->get('/inventory/transfers')->assertOk();
        $this->get('/inventory/transfers/create')->assertOk()->assertSee('North Branch');
        $this->get('/inventory/suppliers')->assertOk();
        $this->get('/inventory/categories')->assertOk();
    }

    public function test_the_datatables_return_real_rows(): void
    {
        $this->actingAs($this->admin);
        $this->dt('/inventory/items', ['sku', 'name', 'category', 'stock', 'min_stock', 'is_active', 'actions'], 'glove', notSearchable: ['stock', 'min_stock', 'is_active', 'actions'])
            ->assertOk()->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.stock', fn ($v) => str_contains($v, '10 box'));
        $this->dt('/inventory/items', ['sku', 'name', 'category', 'stock', 'min_stock', 'is_active', 'actions'], 'nothing-like-this', notSearchable: ['stock', 'min_stock', 'is_active', 'actions'])->assertJsonPath('recordsFiltered', 0);
        $this->dt('/inventory/items', ['sku', 'name', 'category', 'stock', 'min_stock', 'is_active', 'actions'], '', ['status' => 'low'], ['stock', 'min_stock', 'is_active', 'actions'], 3)->assertOk()->assertJsonPath('recordsFiltered', 0);   // 10 on hand, minimum 5
        $this->dt('/inventory/movements', ['occurred_on', 'item', 'type', 'quantity', 'balance_after', 'value_change', 'batch', 'reason', 'user'], 'GLV', notSearchable: ['occurred_on', 'type', 'quantity', 'balance_after', 'value_change', 'batch', 'user'])
            ->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->dt('/inventory/purchases', ['purchase_number', 'purchase_date', 'supplier', 'supplier_invoice_no', 'total_amount', 'status'], 'Depot', notSearchable: ['purchase_date', 'total_amount', 'status'])->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->dt('/inventory/suppliers', ['name', 'contact_person', 'phone', 'purchases_count', 'is_active', 'actions'], 'Depot', notSearchable: ['purchases_count', 'is_active', 'actions'])->assertOk()->assertJsonPath('recordsFiltered', 1);
        $this->dt('/inventory/categories', ['name', 'description', 'items_count', 'is_active', 'actions'], '', notSearchable: ['items_count', 'is_active', 'actions'])->assertOk();
        $this->dt('/inventory/transfers', ['transfer_number', 'transfer_date', 'from', 'to', 'items_count'], '', notSearchable: ['transfer_date', 'items_count'])->assertOk();
    }

    // --- validation -------------------------------------------------------------------------

    public function test_item_validation(): void
    {
        $this->actingAs($this->admin);
        $base = ['sku' => 'NEW-1', 'name' => 'Thing', 'unit' => 'pcs', 'is_active' => 1];

        $this->post('/inventory/items', array_merge($base, ['sku' => 'glv-m']))->assertSessionHasErrors('sku');          // taken (case-insensitive)
        $this->post('/inventory/items', array_merge($base, ['sku' => 'bad code!']))->assertSessionHasErrors('sku');
        $this->post('/inventory/items', array_merge($base, ['name' => '']))->assertSessionHasErrors('name');
        $this->post('/inventory/items', array_merge($base, ['unit' => '']))->assertSessionHasErrors('unit');
        $this->post('/inventory/items', array_merge($base, ['min_stock' => '-1']))->assertSessionHasErrors('min_stock');
        $this->post('/inventory/items', array_merge($base, ['min_stock' => '1.2345']))->assertSessionHasErrors('min_stock');
        $this->post('/inventory/items', array_merge($base, ['cost_price' => '1.999']))->assertSessionHasErrors('cost_price');
        $this->post('/inventory/items', array_merge($base, ['category_id' => 999]))->assertSessionHasErrors('category_id');
        $this->post('/inventory/items', $base)->assertSessionHasNoErrors();
    }

    public function test_purchase_usage_adjustment_and_transfer_validation(): void
    {
        $this->actingAs($this->admin);
        $line = ['item_id' => $this->gloves->id, 'quantity' => '1', 'unit_cost' => '10'];
        $today = today()->toDateString();

        $this->post('/inventory/purchases', ['supplier_id' => $this->supplier->id, 'purchase_date' => $today, 'lines' => []])->assertSessionHasErrors('lines');
        $this->post('/inventory/purchases', ['supplier_id' => '', 'purchase_date' => $today, 'lines' => [$line]])->assertSessionHasErrors('supplier_id');
        $this->post('/inventory/purchases', ['supplier_id' => $this->supplier->id, 'purchase_date' => today()->addDay()->toDateString(), 'lines' => [$line]])->assertSessionHasErrors('purchase_date');
        $this->post('/inventory/purchases', ['supplier_id' => $this->supplier->id, 'purchase_date' => $today, 'lines' => [['quantity' => '1', 'unit_cost' => '1']]])->assertSessionHasErrors('lines.0.item_id');
        $this->post('/inventory/purchases', ['supplier_id' => $this->supplier->id, 'purchase_date' => $today, 'lines' => [array_merge($line, ['quantity' => '0'])]])->assertSessionHasErrors('lines.0.quantity');
        $this->post('/inventory/purchases', ['supplier_id' => $this->supplier->id, 'purchase_date' => $today, 'lines' => [array_merge($line, ['unit_cost' => '-5'])]])->assertSessionHasErrors('lines.0.unit_cost');
        $this->assertSame(1, InventoryPurchase::count());      // only the seeded one

        $this->post('/inventory/usage', ['date' => $today, 'lines' => [['item_id' => $this->gloves->id, 'quantity' => '99']]])->assertSessionHasErrors('stock');   // more than on the shelf
        $this->post('/inventory/usage', ['date' => $today, 'lines' => []])->assertSessionHasErrors('lines');
        $this->assertSame('10.000', InventoryStock::value('quantity'));

        $adj = ['type' => 'adjustment_in', 'item_id' => $this->gloves->id, 'quantity' => '1', 'reason' => 'Opening stock', 'date' => $today];
        $this->post('/inventory/adjustments', array_merge($adj, ['reason' => '']))->assertSessionHasErrors('reason');
        $this->post('/inventory/adjustments', array_merge($adj, ['type' => 'usage']))->assertSessionHasErrors('type');
        $this->post('/inventory/adjustments', array_merge($adj, ['type' => 'transfer_in']))->assertSessionHasErrors('type');
        $this->post('/inventory/adjustments', array_merge($adj, ['quantity' => '0']))->assertSessionHasErrors('quantity');
        $this->post('/inventory/adjustments', array_merge($adj, ['type' => 'damaged', 'quantity' => '50']))->assertSessionHasErrors('stock');
        $this->assertSame('10.000', InventoryStock::value('quantity'));

        $tr = ['from_branch_id' => $this->main->id, 'to_branch_id' => $this->north->id, 'transfer_date' => $today, 'lines' => [['item_id' => $this->gloves->id, 'quantity' => '1']]];
        $this->post('/inventory/transfers', array_merge($tr, ['to_branch_id' => $this->main->id]))->assertSessionHasErrors('to_branch_id');
        $this->post('/inventory/transfers', array_merge($tr, ['lines' => [['item_id' => $this->gloves->id, 'quantity' => '500']]]))->assertSessionHasErrors('stock');
        $this->assertSame(0, InventoryTransfer::count());
    }

    public function test_item_lot_rules_are_fixed_once_it_has_history_and_such_items_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin);
        $payload = ['sku' => 'GLV-M', 'name' => 'Gloves M', 'unit' => 'box', 'is_active' => 1, 'track_batches' => 1];
        $this->put("/inventory/items/{$this->gloves->id}", $payload)->assertSessionHasErrors('track_batches');
        $this->assertFalse($this->gloves->fresh()->track_batches);
        $this->put("/inventory/items/{$this->gloves->id}", array_diff_key($payload, ['track_batches' => 1]))->assertSessionHasNoErrors();   // other edits are fine

        $this->delete("/inventory/items/{$this->gloves->id}")->assertSessionHas('error');
        $this->assertNotNull(InventoryItem::find($this->gloves->id));

        $fresh = InventoryItem::create(['sku' => 'TMP', 'name' => 'Unused', 'unit' => 'pcs', 'is_active' => true]);
        $this->delete("/inventory/items/{$fresh->id}")->assertSessionHas('success');
        $this->assertNull(InventoryItem::find($fresh->id));
    }

    public function test_receiving_through_the_screen_is_once_only_and_cancelling_needs_a_reason(): void
    {
        $this->actingAs($this->admin);
        $this->post('/inventory/purchases', ['supplier_id' => $this->supplier->id, 'purchase_date' => today()->toDateString(), 'lines' => [['item_id' => $this->gloves->id, 'quantity' => '2', 'unit_cost' => '100']]])->assertSessionHasNoErrors();
        $p = InventoryPurchase::latest('id')->firstOrFail();
        $this->assertSame('ordered', $p->status->value);
        $this->assertSame('10.000', InventoryStock::value('quantity'));

        $this->post("/inventory/purchases/{$p->id}/cancel", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/inventory/purchases/{$p->id}/receive")->assertSessionHasNoErrors();
        $this->assertSame('12.000', InventoryStock::value('quantity'));
        $this->post("/inventory/purchases/{$p->id}/receive")->assertSessionHasErrors('stock');       // a second click does nothing
        $this->post("/inventory/purchases/{$p->id}/cancel", ['reason' => 'Too late'])->assertSessionHasErrors('stock');
        $this->assertSame('12.000', InventoryStock::value('quantity'));
    }

    // --- organization isolation ------------------------------------------------------------

    public function test_another_clinic_cannot_see_or_use_this_clinics_inventory(): void
    {
        $purchase = InventoryPurchase::withoutGlobalScopes()->firstOrFail();
        $itemB = $this->inB(fn () => InventoryItem::create(['sku' => 'GLV-M', 'name' => 'Beta gloves', 'unit' => 'box', 'is_active' => true]));   // same SKU is fine in another clinic
        $this->assertSame($this->orgB->id, $itemB->organization_id);
        $supplierB = $this->inB(fn () => InventorySupplier::create(['name' => 'Beta Supplies', 'is_active' => true]));

        $this->actingAs($this->adminB);
        $this->get("/inventory/items/{$this->gloves->id}")->assertNotFound();
        $this->get("/inventory/items/{$this->gloves->id}/edit")->assertNotFound();
        $this->put("/inventory/items/{$this->gloves->id}", ['sku' => 'HACK', 'name' => 'x', 'unit' => 'pcs'])->assertNotFound();
        $this->delete("/inventory/items/{$this->gloves->id}")->assertNotFound();
        $this->get("/inventory/purchases/{$purchase->id}")->assertNotFound();
        $this->post("/inventory/purchases/{$purchase->id}/cancel", ['reason' => 'sabotage'])->assertNotFound();
        $this->get("/inventory/suppliers/{$this->supplier->id}/edit")->assertNotFound();

        $cols = ['sku', 'name', 'category', 'stock', 'min_stock', 'is_active', 'actions'];
        $this->dt('/inventory/items', $cols, notSearchable: ['stock', 'min_stock', 'is_active', 'actions'])->assertOk()->assertJsonPath('recordsTotal', 1)->assertSee('Beta gloves')->assertDontSee('Gloves M');
        $this->dt('/inventory/movements', ['occurred_on', 'item', 'type', 'quantity', 'balance_after', 'value_change', 'batch', 'reason', 'user'], notSearchable: ['occurred_on', 'type', 'quantity', 'balance_after', 'value_change', 'batch', 'user'])->assertJsonPath('recordsTotal', 0);
        $this->dt('/inventory/purchases', ['purchase_number', 'purchase_date', 'supplier', 'supplier_invoice_no', 'total_amount', 'status'], notSearchable: ['purchase_date', 'total_amount', 'status'])->assertJsonPath('recordsTotal', 0);
        $this->dt('/inventory/suppliers', ['name', 'contact_person', 'phone', 'purchases_count', 'is_active', 'actions'], notSearchable: ['purchases_count', 'is_active', 'actions'])->assertJsonPath('recordsTotal', 1);

        // ids smuggled into forms are rejected
        $today = today()->toDateString();
        $this->post('/inventory/usage', ['date' => $today, 'lines' => [['item_id' => $this->gloves->id, 'quantity' => '1']]])->assertSessionHasErrors('lines.0.item_id');
        $this->post('/inventory/purchases', ['supplier_id' => $this->supplier->id, 'purchase_date' => $today, 'lines' => [['item_id' => $itemB->id, 'quantity' => '1', 'unit_cost' => '1']]])->assertSessionHasErrors('supplier_id');
        $this->post('/inventory/purchases', ['supplier_id' => $supplierB->id, 'purchase_date' => $today, 'lines' => [['item_id' => $this->gloves->id, 'quantity' => '1', 'unit_cost' => '1']]])->assertSessionHasErrors('lines.0.item_id');
        $this->post('/inventory/adjustments', ['type' => 'damaged', 'item_id' => $this->gloves->id, 'quantity' => '1', 'reason' => 'attack', 'date' => $today])->assertSessionHasErrors('item_id');
        $this->post('/inventory/items', ['sku' => 'X1', 'name' => 'x', 'unit' => 'pcs', 'category_id' => InventoryCategory::withoutGlobalScopes()->create(['name' => 'A cat', 'organization_id' => $this->main->organization_id])->id])->assertSessionHasErrors('category_id');
        $this->post('/inventory/transfers', ['from_branch_id' => $this->branchB->id, 'to_branch_id' => $this->main->id, 'transfer_date' => $today, 'lines' => [['item_id' => $itemB->id, 'quantity' => '1']]])->assertSessionHasErrors('to_branch_id');

        $this->assertSame('10.000', InventoryStock::withoutGlobalScopes()->where('item_id', $this->gloves->id)->value('quantity'));
        $this->assertSame(1, InventoryMovement::withoutGlobalScopes()->count());

        // and the reverse: clinic A never sees Beta's item
        $this->actingAs($this->admin)->get("/inventory/items/{$itemB->id}")->assertNotFound();
    }

    public function test_the_two_clinics_keep_separate_stock_settings(): void
    {
        $this->actingAs($this->adminB)->put('/inventory/settings', ['allow_negative' => 1, 'expiry_days' => 10])->assertSessionHasNoErrors();

        $key = InventoryStockService::SETTING_ALLOW_NEGATIVE;
        $this->assertSame('1', Setting::get($key, '0', $this->orgB->id));
        $this->assertSame('0', Setting::get($key, '0', $this->main->organization_id));    // clinic A still refuses negative stock
    }

    // --- branch isolation ----------------------------------------------------------------------------

    public function test_stock_belongs_to_one_branch_and_other_branches_neither_see_nor_use_it(): void
    {
        $this->actingAs($this->admin);
        $cols = ['sku', 'name', 'category', 'stock', 'min_stock', 'is_active', 'actions'];
        $skip = ['stock', 'min_stock', 'is_active', 'actions'];

        $this->dt('/inventory/items', $cols, notSearchable: $skip)->assertSee('10 box');                       // main branch (the first one)
        $this->withSession(['branch_id' => $this->north->id]);
        $this->dt('/inventory/items', $cols, notSearchable: $skip)->assertSee('0 box')->assertDontSee('10 box');
        $this->get("/inventory/items/{$this->gloves->id}")->assertOk();                                       // the catalogue is shared...
        $this->dt('/inventory/movements', ['occurred_on', 'item', 'type', 'quantity', 'balance_after', 'value_change', 'batch', 'reason', 'user'], notSearchable: ['occurred_on', 'type', 'quantity', 'balance_after', 'value_change', 'batch', 'user'])
            ->assertJsonPath('recordsTotal', 0);                                                                // ...the history is not
        $purchase = InventoryPurchase::withoutGlobalScopes()->firstOrFail();
        $this->get("/inventory/purchases/{$purchase->id}")->assertNotFound();                                   // a purchase of the main branch

        // working in North, usage is refused: its shelf is empty even though Main has 10
        $this->post('/inventory/usage', ['date' => today()->toDateString(), 'lines' => [['item_id' => $this->gloves->id, 'quantity' => '1']]])->assertSessionHasErrors('stock');
        $this->assertSame('10.000', InventoryStock::withoutGlobalScopes()->where('branch_id', $this->main->id)->value('quantity'));
        $this->assertSame(1, InventoryMovement::withoutGlobalScopes()->count());

        // a purchase made while in North lands in North only
        $this->post('/inventory/purchases', ['supplier_id' => $this->supplier->id, 'purchase_date' => today()->toDateString(), 'receive_now' => 1, 'lines' => [['item_id' => $this->gloves->id, 'quantity' => '4', 'unit_cost' => '90']]])->assertSessionHasNoErrors();
        $this->assertSame('4.000', InventoryStock::withoutGlobalScopes()->where('branch_id', $this->north->id)->value('quantity'));
        $this->assertSame('10.000', InventoryStock::withoutGlobalScopes()->where('branch_id', $this->main->id)->value('quantity'));
    }

    public function test_all_branches_view_only_totals_the_branches_the_person_may_use(): void
    {
        $south = Branch::create(['name' => 'South Branch', 'code' => 'SOU', 'is_active' => true]);
        $this->receive($this->gloves, '7', '100', $this->north);
        $this->receive($this->gloves, '100', '100', $south);
        $carol = User::factory()->create(['name' => 'Carol'])->assignRole('receptionist');
        $carol->branches()->sync([$this->main->id, $this->north->id]);       // not South

        $cols = ['sku', 'name', 'category', 'stock', 'min_stock', 'is_active', 'actions'];
        $this->actingAs($carol)->withSession(['branch_id' => 'all'])
            ->dt('/inventory/items', $cols, notSearchable: ['stock', 'min_stock', 'is_active', 'actions'])->assertSee('17 box')->assertDontSee('117 box');
        $this->get('/inventory/valuation')->assertOk()->assertDontSee('South Branch')->assertSee('North Branch');
    }

    public function test_transfer_visibility_follows_branch_access(): void
    {
        $south = Branch::create(['name' => 'South Branch', 'code' => 'SOU', 'is_active' => true]);
        $transfer = app(InventoryTransferService::class)->transfer($this->main->id, $this->north->id, ['transfer_date' => today()->toDateString(), 'lines' => [['item_id' => $this->gloves->id, 'quantity' => '1']]]);

        $southOnly = User::factory()->create(['name' => 'Sam'])->assignRole('receptionist');
        $southOnly->branches()->sync([$south->id]);
        $northOnly = User::factory()->create(['name' => 'Nora'])->assignRole('receptionist');
        $northOnly->branches()->sync([$this->north->id]);

        $this->actingAs($southOnly)->get("/inventory/transfers/{$transfer->id}")->assertForbidden();
        $this->actingAs($northOnly)->get("/inventory/transfers/{$transfer->id}")->assertOk();      // the receiving branch sees it
        $this->actingAs($this->rita)->get("/inventory/transfers/{$transfer->id}")->assertOk();      // so does the sending one
        $this->actingAs($this->doctor)->get("/inventory/transfers/{$transfer->id}")->assertOk();
        $this->actingAs($this->adminB)->get("/inventory/transfers/{$transfer->id}")->assertNotFound();

        $this->actingAs($southOnly)->dt('/inventory/transfers', ['transfer_number', 'transfer_date', 'from', 'to', 'items_count'], notSearchable: ['transfer_date', 'items_count'])->assertJsonPath('recordsTotal', 0);
        $this->actingAs($northOnly)->dt('/inventory/transfers', ['transfer_number', 'transfer_date', 'from', 'to', 'items_count'], notSearchable: ['transfer_date', 'items_count'])->assertJsonPath('recordsTotal', 1);
    }

    public function test_a_person_cannot_send_stock_from_or_to_a_branch_they_cannot_work_in(): void
    {
        $this->actingAs($this->rita);       // Main only
        $payload = ['transfer_date' => today()->toDateString(), 'lines' => [['item_id' => $this->gloves->id, 'quantity' => '1']]];
        $this->post('/inventory/transfers', $payload + ['from_branch_id' => $this->main->id, 'to_branch_id' => $this->north->id])->assertSessionHasErrors('to_branch_id');
        $this->post('/inventory/transfers', $payload + ['from_branch_id' => $this->north->id, 'to_branch_id' => $this->main->id])->assertSessionHasErrors('from_branch_id');
        $this->assertSame(0, InventoryTransfer::withoutGlobalScopes()->count());
    }

    // --- reports ------------------------------------------------------------------------------------------

    public function test_inventory_reports_are_registered_and_run_with_real_figures(): void
    {
        $this->actingAs($this->admin);
        app(InventoryStockService::class)->usage([['item_id' => $this->gloves->id, 'quantity' => '6']]);   // leaves 4, below the minimum of 5
        app(InventoryStockService::class)->adjust(InventoryMovementType::Damaged, ['item_id' => $this->gloves->id, 'quantity' => '1'], 'Dropped');
        $exp = InventoryItem::create(['sku' => 'EXP-1', 'name' => 'Etchant', 'unit' => 'ml', 'track_expiry' => true, 'is_active' => true]);
        app(InventoryPurchaseService::class)->create(['supplier_id' => $this->supplier->id, 'purchase_date' => today()->toDateString(), 'lines' => [['item_id' => $exp->id, 'quantity' => '2', 'unit_cost' => '10', 'expiry_date' => today()->addDays(5)->toDateString()]]], true);

        $keys = ['inventory-stock', 'inventory-low-stock', 'inventory-expiry', 'inventory-movements', 'inventory-purchases'];
        foreach ($keys as $key) {
            $this->assertArrayHasKey($key, ReportRegistry::all());
            $this->get("/reports/{$key}")->assertOk();
        }
        $this->get('/reports/inventory-stock')->assertSee('Gloves M')->assertSee('₹3')->assertSee('Etchant');
        $this->get('/reports/inventory-low-stock')->assertSee('Gloves M');
        $this->get('/reports/inventory-expiry')->assertSee('Etchant');
        $this->get('/reports/inventory-movements')->assertSee('Dropped')->assertSee('Damaged');
        $this->get('/reports/inventory-movements?status=damaged')->assertSee('Dropped');
        $this->get('/reports/inventory-purchases')->assertSee('Dental Depot')->assertSee('PUR-');

        foreach ($keys as $key) {
            $this->get("/reports/{$key}/excel")->assertOk();
            $this->get("/reports/{$key}/pdf")->assertOk();
        }
        $this->actingAs($this->rita)->get('/reports/inventory-stock')->assertForbidden();   // reports stay admin-only
    }
}
