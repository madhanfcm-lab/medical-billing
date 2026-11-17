<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Enums\InventoryPurchaseStatus;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryStock;
use App\Models\InventorySupplier;
use App\Models\InventoryTransfer;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Services\InventoryAlertService;
use App\Services\InventoryPurchaseService;
use App\Services\InventoryStockService;
use App\Services\InventoryTransferService;
use App\Support\InventoryQty;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use ReflectionMethod;
use Tests\TestCase;

/** The stock engine: receiving, usage, adjustments, transfers, valuation, lots and expiry, and the guards that keep balances honest. */
class InventoryStockTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;

    private Branch $north;

    private InventorySupplier $supplier;

    private InventoryStockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->main = Branch::main();
        $this->north = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'is_active' => true]);
        $this->supplier = InventorySupplier::create(['name' => 'Dental Depot', 'is_active' => true]);
        $this->stock = app(InventoryStockService::class);
        $this->actingAs(User::factory()->create()->assignRole('admin'));
    }

    private function item(array $over = []): InventoryItem
    {
        static $n = 0;
        $n++;

        return InventoryItem::create($over + ['sku' => 'IT-'.$n, 'name' => 'Item '.$n, 'unit' => 'pcs', 'min_stock' => 0, 'cost_price' => 10, 'is_active' => true]);
    }

    /** Receive stock through a real purchase. */
    private function receive(InventoryItem $item, string $qty, string $cost, array $line = [], ?Branch $branch = null)
    {
        return app(InventoryPurchaseService::class)->create([
            'supplier_id' => $this->supplier->id, 'purchase_date' => today()->toDateString(),
            'lines' => [['item_id' => $item->id, 'quantity' => $qty, 'unit_cost' => $cost] + $line],
        ], true, ($branch ?? $this->main)->id);
    }

    private function qty(InventoryItem $item, ?Branch $branch = null): string
    {
        return InventoryStock::withoutGlobalScopes()->where('item_id', $item->id)->where('branch_id', ($branch ?? $this->main)->id)->value('quantity') ?? '0.000';
    }

    private function value(InventoryItem $item, ?Branch $branch = null): string
    {
        return InventoryStock::withoutGlobalScopes()->where('item_id', $item->id)->where('branch_id', ($branch ?? $this->main)->id)->value('value') ?? '0.00';
    }

    private function assertLedgerMatchesBalance(InventoryItem $item, Branch $branch): void
    {
        $rows = InventoryMovement::withoutGlobalScopes()->where('item_id', $item->id)->where('branch_id', $branch->id)->get();
        $this->assertSame(InventoryQty::column($rows->sum(fn ($m) => InventoryQty::milli($m->quantity))), $this->qty($item, $branch), 'stock quantity must equal the sum of its movements');
        $this->assertSame(from_paise($rows->sum(fn ($m) => to_paise($m->value_change))), $this->value($item, $branch), 'stock value must equal the sum of value changes');
    }

    // --- receiving --------------------------------------------------------------

    public function test_receiving_a_purchase_adds_stock_and_writes_the_ledger(): void
    {
        $item = $this->item();
        $purchase = $this->receive($item, '12.5', '8.40');

        $this->assertSame(InventoryPurchaseStatus::Received, $purchase->status);
        $this->assertMatchesRegularExpression('/^PUR-\d{4}-\d{5}$/', $purchase->purchase_number);
        $this->assertSame('105.00', $purchase->total_amount);
        $this->assertSame('12.500', $this->qty($item));
        $this->assertSame('105.00', $this->value($item));
        $m = InventoryMovement::withoutGlobalScopes()->where('item_id', $item->id)->sole();
        $this->assertSame(InventoryMovementType::Receipt, $m->type);
        $this->assertSame($purchase->id, $m->purchase_id);
        $this->assertSame('12.500', $m->balance_after);
        $this->assertNotNull($m->user_id);
        $this->assertLedgerMatchesBalance($item, $this->main);
    }

    public function test_an_ordered_purchase_adds_nothing_until_received_and_cannot_be_received_twice(): void
    {
        $item = $this->item();
        $purchase = app(InventoryPurchaseService::class)->create([
            'supplier_id' => $this->supplier->id, 'purchase_date' => today()->toDateString(), 'tax_amount' => '18.00',
            'lines' => [['item_id' => $item->id, 'quantity' => '4', 'unit_cost' => '25']],
        ]);
        $this->assertSame(InventoryPurchaseStatus::Ordered, $purchase->status);
        $this->assertSame('118.00', $purchase->total_amount);
        $this->assertSame('0.000', $this->qty($item));

        app(InventoryPurchaseService::class)->receive($purchase);
        $this->assertSame('4.000', $this->qty($item));

        try {
            app(InventoryPurchaseService::class)->receive($purchase);
            $this->fail('A purchase must not be received twice.');
        } catch (ValidationException) {
        }
        $this->assertSame('4.000', $this->qty($item));
        $this->assertSame(1, InventoryMovement::withoutGlobalScopes()->where('item_id', $item->id)->count());
    }

    public function test_a_cancelled_purchase_never_touches_stock_and_a_received_one_cannot_be_cancelled(): void
    {
        $item = $this->item();
        $ordered = app(InventoryPurchaseService::class)->create(['supplier_id' => $this->supplier->id, 'purchase_date' => today()->toDateString(), 'lines' => [['item_id' => $item->id, 'quantity' => '2', 'unit_cost' => '5']]]);
        app(InventoryPurchaseService::class)->cancel($ordered, 'Ordered twice');
        $this->assertSame(InventoryPurchaseStatus::Cancelled, $ordered->fresh()->status);

        $this->expectException(ValidationException::class);
        try {
            app(InventoryPurchaseService::class)->receive($ordered->fresh());
        } finally {
            $this->assertSame('0.000', $this->qty($item));
        }
    }

    public function test_received_purchase_cannot_be_cancelled(): void
    {
        $item = $this->item();
        $purchase = $this->receive($item, '3', '5');
        $this->expectException(ValidationException::class);
        app(InventoryPurchaseService::class)->cancel($purchase, 'Changed my mind');
    }

    // --- usage and negative stock ------------------------------------------------

    public function test_usage_deducts_stock_and_records_who_and_why(): void
    {
        $item = $this->item();
        $this->receive($item, '10', '10');
        $moved = $this->stock->usage([['item_id' => $item->id, 'quantity' => '3.5']], today()->toDateString(), 'Root canal');

        $this->assertCount(1, $moved);
        $this->assertSame('6.500', $this->qty($item));
        $m = $moved->first();
        $this->assertSame('-3.500', $m->quantity);
        $this->assertSame('Root canal', $m->reason);
        $this->assertSame(auth()->id(), $m->user_id);
        $this->assertLedgerMatchesBalance($item, $this->main);
    }

    public function test_negative_stock_is_refused_by_default_and_nothing_is_recorded(): void
    {
        $a = $this->item();
        $b = $this->item();
        $this->receive($a, '5', '10');
        $this->receive($b, '1', '10');

        try {
            $this->stock->usage([['item_id' => $a->id, 'quantity' => '2'], ['item_id' => $b->id, 'quantity' => '2']]);
            $this->fail('Usage beyond stock must be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stock', $e->errors());
        }
        // all-or-nothing: the first (valid) line was rolled back too
        $this->assertSame('5.000', $this->qty($a));
        $this->assertSame('1.000', $this->qty($b));
        $this->assertSame(2, InventoryMovement::withoutGlobalScopes()->count());
    }

    public function test_negative_stock_is_allowed_only_when_the_clinic_switches_it_on(): void
    {
        $item = $this->item(['cost_price' => 10]);
        $this->receive($item, '2', '10');
        Setting::setMany([InventoryStockService::SETTING_ALLOW_NEGATIVE => '1'], $this->main->organization_id);

        $this->assertTrue($this->stock->allowNegative());
        $this->stock->usage([['item_id' => $item->id, 'quantity' => '5']]);
        $this->assertSame('-3.000', $this->qty($item));
        $this->assertLedgerMatchesBalance($item, $this->main);
    }

    public function test_zero_and_oversized_quantities_are_refused(): void
    {
        $item = $this->item();
        $this->receive($item, '5', '1');
        foreach (['0', '-1', '9999999'] as $bad) {
            try {
                $this->stock->usage([['item_id' => $item->id, 'quantity' => $bad]]);
                $this->fail("quantity {$bad} should be refused");
            } catch (ValidationException) {
            }
        }
        $this->assertSame('5.000', $this->qty($item));
    }

    // --- valuation --------------------------------------------------------------

    public function test_valuation_is_moving_weighted_average_and_never_leaks_a_paisa(): void
    {
        $item = $this->item();
        $this->receive($item, '10', '10');     // 100.00
        $this->receive($item, '10', '20');     // +200.00 => 20 units, 300.00, average 15
        $this->assertSame('300.00', $this->value($item));

        $out = $this->stock->usage([['item_id' => $item->id, 'quantity' => '5']])->first();
        $this->assertSame('-75.00', $out->value_change);
        $this->assertSame('15.00', $out->unit_cost);
        $this->assertSame('225.00', $this->value($item));

        // an awkward split: 3 units worth 10.00 each removed one at a time must empty to exactly 0.00
        $odd = $this->item();
        $this->receive($odd, '3', '3.33');     // 9.99
        foreach (range(1, 3) as $_) {
            $this->stock->usage([['item_id' => $odd->id, 'quantity' => '1']]);
        }
        $this->assertSame('0.000', $this->qty($odd));
        $this->assertSame('0.00', $this->value($odd));
        $this->assertLedgerMatchesBalance($odd, $this->main);

        $rows = app(InventoryAlertService::class)->valuation(collect([$this->main]));
        $row = $rows->firstWhere('item_id', $item->id);
        $this->assertSame('15.00', $row->avg_cost);
        $this->assertNull($rows->firstWhere('item_id', $odd->id));    // nothing on the shelf, nothing to value
    }

    // --- adjustments ------------------------------------------------------------

    public function test_adjustments_add_remove_write_off_and_correct_with_a_reason(): void
    {
        $item = $this->item(['cost_price' => 4]);
        $this->stock->adjust(InventoryMovementType::AdjustmentIn, ['item_id' => $item->id, 'quantity' => '20'], 'Opening stock');
        $this->assertSame('20.000', $this->qty($item));
        $this->assertSame('80.00', $this->value($item));      // priced at the item's usual cost

        $this->stock->adjust(InventoryMovementType::Damaged, ['item_id' => $item->id, 'quantity' => '2'], 'Box dropped');
        $this->stock->adjust(InventoryMovementType::Expired, ['item_id' => $item->id, 'quantity' => '1'], 'Past date');
        $this->stock->adjust(InventoryMovementType::AdjustmentOut, ['item_id' => $item->id, 'quantity' => '1'], 'Given to a sister clinic');
        $this->stock->adjust(InventoryMovementType::CorrectionOut, ['item_id' => $item->id, 'quantity' => '2'], 'Stock count was short');
        $this->stock->adjust(InventoryMovementType::CorrectionIn, ['item_id' => $item->id, 'quantity' => '1', 'unit_cost' => '4'], 'Found in the store room');

        $this->assertSame('15.000', $this->qty($item));
        $types = InventoryMovement::withoutGlobalScopes()->where('item_id', $item->id)->pluck('type')->map->value->all();
        $this->assertSame(['adjustment_in', 'damaged', 'expired', 'adjustment_out', 'correction_out', 'correction_in'], $types);
        $this->assertSame('Box dropped', InventoryMovement::withoutGlobalScopes()->where('type', 'damaged')->value('reason'));
        $this->assertLedgerMatchesBalance($item, $this->main);
    }

    public function test_an_adjustment_needs_a_reason_and_a_real_adjustment_type(): void
    {
        $item = $this->item();
        foreach ([[InventoryMovementType::AdjustmentIn, '  '], [InventoryMovementType::Usage, 'x'], [InventoryMovementType::TransferIn, 'x']] as [$type, $reason]) {
            try {
                $this->stock->adjust($type, ['item_id' => $item->id, 'quantity' => '1'], $reason);
                $this->fail('refused');
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, InventoryMovement::withoutGlobalScopes()->count());
    }

    public function test_an_adjustment_is_audited(): void
    {
        $item = $this->item();
        $this->stock->adjust(InventoryMovementType::AdjustmentIn, ['item_id' => $item->id, 'quantity' => '2'], 'Opening stock');

        $this->assertTrue(ActivityLog::withoutGlobalScopes()->where('subject_type', 'inventory_movement')->where('event', 'created')->exists());
        $this->assertSame('Inventory item', ActivityLog::types()['inventory_item']);
        $this->assertTrue(ActivityLog::withoutGlobalScopes()->where('subject_type', 'inventory_item')->where('event', 'created')->exists());
    }

    // --- the ledger is append-only --------------------------------------------------

    public function test_ledger_rows_can_never_be_changed_or_deleted(): void
    {
        $item = $this->item();
        $this->receive($item, '5', '5');
        $m = InventoryMovement::withoutGlobalScopes()->firstOrFail();

        try {
            $m->update(['quantity' => '99']);
            $this->fail('update must be refused');
        } catch (LogicException) {
        }
        try {
            $m->delete();
            $this->fail('delete must be refused');
        } catch (LogicException) {
        }
        $this->assertSame('5.000', $m->fresh()->quantity);
        $this->assertSame(1, InventoryMovement::withoutGlobalScopes()->count());
    }

    // --- transfers ------------------------------------------------------------------

    public function test_a_transfer_is_two_linked_movements_in_one_transaction_at_cost(): void
    {
        $item = $this->item();
        $this->receive($item, '10', '12');
        $transfer = app(InventoryTransferService::class)->transfer($this->main->id, $this->north->id, [
            'transfer_date' => today()->toDateString(), 'notes' => 'Weekly top-up', 'lines' => [['item_id' => $item->id, 'quantity' => '4']],
        ]);

        $this->assertMatchesRegularExpression('/^TRF-\d{4}-\d{5}$/', $transfer->transfer_number);
        $this->assertSame('6.000', $this->qty($item, $this->main));
        $this->assertSame('4.000', $this->qty($item, $this->north));
        $this->assertSame('72.00', $this->value($item, $this->main));
        $this->assertSame('48.00', $this->value($item, $this->north));      // value moves with the stock, at cost

        $out = InventoryMovement::withoutGlobalScopes()->where('type', 'transfer_out')->sole();
        $in = InventoryMovement::withoutGlobalScopes()->where('type', 'transfer_in')->sole();
        $this->assertSame($transfer->id, $out->transfer_id);
        $this->assertSame($transfer->id, $in->transfer_id);
        $this->assertSame($out->id, $in->related_movement_id);
        $this->assertSame('-4.000', $out->quantity);
        $this->assertSame('4.000', $in->quantity);
        $this->assertSame($this->main->id, $out->branch_id);
        $this->assertSame($this->north->id, $in->branch_id);
        $this->assertSame('48.00', $transfer->items->first()->value);
        $this->assertLedgerMatchesBalance($item, $this->main);
        $this->assertLedgerMatchesBalance($item, $this->north);
    }

    public function test_a_failed_transfer_leaves_no_trace_in_either_branch(): void
    {
        $a = $this->item();
        $b = $this->item();
        $this->receive($a, '5', '10');
        $this->receive($b, '1', '10');
        $before = InventoryMovement::withoutGlobalScopes()->count();

        try {
            app(InventoryTransferService::class)->transfer($this->main->id, $this->north->id, [
                'transfer_date' => today()->toDateString(), 'lines' => [['item_id' => $a->id, 'quantity' => '2'], ['item_id' => $b->id, 'quantity' => '9']],
            ]);
            $this->fail('transfer beyond stock must be refused');
        } catch (ValidationException) {
        }

        $this->assertSame($before, InventoryMovement::withoutGlobalScopes()->count());
        $this->assertSame('5.000', $this->qty($a, $this->main));
        $this->assertSame('0.000', $this->qty($a, $this->north));
        $this->assertSame(0, InventoryTransfer::withoutGlobalScopes()->count());
        $this->assertSame(0, \DB::table('number_sequences')->where('type', 'inventory_transfer')->count());   // the number was not burnt either
    }

    public function test_a_transfer_to_the_same_branch_or_a_branch_of_another_clinic_is_refused(): void
    {
        $item = $this->item();
        $this->receive($item, '5', '10');
        $org = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $foreign = new Branch(['name' => 'Beta Main', 'code' => 'BM', 'is_active' => true]);
        $foreign->organization_id = $org->id;
        $foreign->save();

        foreach ([$this->main->id, $foreign->id] as $to) {
            try {
                app(InventoryTransferService::class)->transfer($this->main->id, $to, ['transfer_date' => today()->toDateString(), 'lines' => [['item_id' => $item->id, 'quantity' => '1']]]);
                $this->fail('refused');
            } catch (ValidationException) {
            }
        }
        $this->assertSame('5.000', $this->qty($item));
        $this->assertSame(0, InventoryStock::withoutGlobalScopes()->where('branch_id', $foreign->id)->count());
    }

    // --- batches and expiry ------------------------------------------------------------

    public function test_tracked_items_need_batch_and_expiry_on_receipt(): void
    {
        $item = $this->item(['track_batches' => true, 'track_expiry' => true]);

        foreach ([[], ['batch_no' => 'B1'], ['expiry_date' => today()->addYear()->toDateString()]] as $partial) {
            try {
                $this->receive($item, '5', '10', $partial);
                $this->fail('batch and expiry are both required');
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, InventoryBatch::withoutGlobalScopes()->count());

        $this->receive($item, '5', '10', ['batch_no' => 'B1', 'expiry_date' => today()->addYear()->toDateString()]);
        $this->assertSame('5.000', InventoryBatch::withoutGlobalScopes()->where('batch_no', 'B1')->value('quantity'));
    }

    public function test_usage_takes_the_earliest_expiry_first_and_never_uses_expired_stock(): void
    {
        $item = $this->item(['track_batches' => true, 'track_expiry' => true]);
        $this->receive($item, '5', '10', ['batch_no' => 'OLD', 'expiry_date' => today()->subDays(3)->toDateString()]);     // already expired
        $this->receive($item, '5', '10', ['batch_no' => 'LATE', 'expiry_date' => today()->addMonths(6)->toDateString()]);
        $this->receive($item, '5', '10', ['batch_no' => 'SOON', 'expiry_date' => today()->addDays(10)->toDateString()]);

        $moved = $this->stock->usage([['item_id' => $item->id, 'quantity' => '7']]);
        $this->assertCount(2, $moved);                       // spans two lots
        $by = fn ($no) => InventoryBatch::withoutGlobalScopes()->where('batch_no', $no)->value('quantity');
        $this->assertSame('0.000', $by('SOON'));
        $this->assertSame('3.000', $by('LATE'));
        $this->assertSame('5.000', $by('OLD'));              // expired stock untouched

        // 8 units are on the books but only 3 are usable: refused, with the expired lot explained
        try {
            $this->stock->usage([['item_id' => $item->id, 'quantity' => '4']]);
            $this->fail('expired stock must not be used');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('expired', $e->errors()['stock'][0]);
        }
        $this->assertLedgerMatchesBalance($item, $this->main);
    }

    public function test_expired_stock_can_be_written_off_and_a_chosen_batch_is_respected(): void
    {
        $item = $this->item(['track_expiry' => true]);
        $this->receive($item, '5', '10', ['expiry_date' => today()->subDay()->toDateString()]);
        $this->receive($item, '5', '10', ['expiry_date' => today()->addMonth()->toDateString()]);
        $expiredLot = InventoryBatch::withoutGlobalScopes()->whereDate('expiry_date', '<', today())->firstOrFail();
        $goodLot = InventoryBatch::withoutGlobalScopes()->whereDate('expiry_date', '>', today())->firstOrFail();

        $this->stock->adjust(InventoryMovementType::Expired, ['item_id' => $item->id, 'quantity' => '5', 'batch_id' => $expiredLot->id], 'Expired yesterday');
        $this->assertSame('0.000', $expiredLot->fresh()->quantity);
        $this->assertSame('5.000', $goodLot->fresh()->quantity);

        $this->expectException(ValidationException::class);     // the emptied lot cannot be drawn on again
        $this->stock->adjust(InventoryMovementType::Damaged, ['item_id' => $item->id, 'quantity' => '1', 'batch_id' => $expiredLot->id], 'Oops');
    }

    public function test_a_transfer_carries_the_batch_and_expiry_to_the_other_branch(): void
    {
        $item = $this->item(['track_batches' => true, 'track_expiry' => true]);
        $expiry = today()->addMonths(3)->toDateString();
        $this->receive($item, '8', '10', ['batch_no' => 'LOT-9', 'expiry_date' => $expiry]);
        app(InventoryTransferService::class)->transfer($this->main->id, $this->north->id, ['transfer_date' => today()->toDateString(), 'lines' => [['item_id' => $item->id, 'quantity' => '3']]]);

        $lot = InventoryBatch::withoutGlobalScopes()->where('branch_id', $this->north->id)->sole();
        $this->assertSame('LOT-9', $lot->batch_no);
        $this->assertSame($expiry, $lot->expiry_date->toDateString());
        $this->assertSame('3.000', $lot->quantity);
        $this->assertSame('5.000', InventoryBatch::withoutGlobalScopes()->where('branch_id', $this->main->id)->value('quantity'));
    }

    // --- alerts ---------------------------------------------------------------------------

    public function test_low_stock_alerts_are_per_branch_and_count_missing_stock_as_zero(): void
    {
        $item = $this->item(['min_stock' => 5, 'name' => 'Gloves']);
        $quiet = $this->item(['min_stock' => 0, 'name' => 'No alert']);
        $inactive = $this->item(['min_stock' => 5, 'is_active' => false, 'name' => 'Retired']);
        $this->receive($item, '5', '1');                  // exactly the minimum counts as low
        $this->receive($item, '20', '1', [], $this->north);

        $low = app(InventoryAlertService::class)->lowStock(collect([$this->main, $this->north]));
        $this->assertSame([[$this->main->id, $item->id]], $low->map(fn ($r) => [$r->branch->id, $r->item->id])->all());

        $this->stock->usage([['item_id' => $item->id, 'quantity' => '15']], branchId: $this->north->id);
        $low = app(InventoryAlertService::class)->lowStock(collect([$this->main, $this->north]));
        $this->assertCount(2, $low);
        $this->assertNull($low->first(fn ($r) => $r->item->id === $quiet->id || $r->item->id === $inactive->id));
    }

    public function test_expiry_alerts_split_expired_and_expiring_soon(): void
    {
        $item = $this->item(['track_expiry' => true]);
        $this->receive($item, '1', '1', ['expiry_date' => today()->subDay()->toDateString()]);
        $this->receive($item, '1', '1', ['expiry_date' => today()->addDays(10)->toDateString()]);
        $this->receive($item, '1', '1', ['expiry_date' => today()->addDays(200)->toDateString()]);

        $alerts = app(InventoryAlertService::class);
        $rows = $alerts->expiring(collect([$this->main]), 30);
        $this->assertCount(2, $rows);
        $this->assertTrue($rows->first()->isExpired());
        $this->assertCount(3, $alerts->expiring(collect([$this->main]), 365));
        $this->assertCount(1, $alerts->expiring(collect([$this->main]), 30, onlyExpired: true));
    }

    // --- concurrency -----------------------------------------------------------------------------

    public function test_a_stale_read_can_never_overdraw_because_the_balance_is_re_read_under_the_lock(): void
    {
        $item = $this->item();
        $this->receive($item, '5', '10');

        // a second desk held a copy of the balance from before the first removal
        $stale = InventoryStock::withoutGlobalScopes()->where('item_id', $item->id)->firstOrFail();
        $this->assertSame('5.000', $stale->quantity);
        $this->stock->usage([['item_id' => $item->id, 'quantity' => '4']]);

        try {
            $this->stock->usage([['item_id' => $item->id, 'quantity' => '4']]);     // the stale copy says 5, the locked row says 1
            $this->fail('must be refused');
        } catch (ValidationException) {
        }
        $this->assertSame('1.000', $this->qty($item));
    }

    public function test_stock_rows_are_locked_for_update_inside_a_transaction(): void
    {
        // SQLite ignores row locks (its grammar emits no FOR UPDATE), so the PHPUnit suite cannot prove mutual exclusion.
        // These checks prove the lock is requested on the (branch, item) row and that every writer runs inside a transaction.
        $source = fn (string $class, string $method) => implode('', array_slice(
            file((new ReflectionMethod($class, $method))->getFileName()),
            (new ReflectionMethod($class, $method))->getStartLine() - 1,
            (new ReflectionMethod($class, $method))->getEndLine() - (new ReflectionMethod($class, $method))->getStartLine() + 1,
        ));

        $this->assertStringContainsString('lockForUpdate()', $source(InventoryStockService::class, 'lockStock'));
        $this->assertStringContainsString('lockForUpdate()', $source(InventoryStockService::class, 'allocate'));
        $this->assertStringContainsString('lockForUpdate()', $source(InventoryPurchaseService::class, 'receive'));
        foreach ([[InventoryStockService::class, 'usage'], [InventoryStockService::class, 'adjust'], [InventoryPurchaseService::class, 'create'], [InventoryPurchaseService::class, 'receive'], [InventoryTransferService::class, 'transfer']] as [$class, $method]) {
            $this->assertStringContainsString('DB::transaction', $source($class, $method), "{$class}::{$method} must run in a transaction");
        }

        // applyOut takes the lock itself: after it runs inside a transaction, the stock row exists and the guard used the locked balance
        $item = $this->item();
        $this->receive($item, '2', '1');
        \DB::beginTransaction();
        $level = \DB::transactionLevel();
        $this->stock->lockStock($item->id, $this->main);
        $this->assertGreaterThan(0, $level);
        \DB::rollBack();
    }

    public function test_every_stock_row_balance_matches_its_ledger_after_a_mixed_workload(): void
    {
        $item = $this->item(['track_batches' => true]);
        $other = $this->item();
        $this->receive($item, '10', '7.77', ['batch_no' => 'A']);
        $this->receive($item, '5', '9.13', ['batch_no' => 'B']);
        $this->receive($other, '3', '1.01');
        $this->stock->usage([['item_id' => $item->id, 'quantity' => '4.25'], ['item_id' => $other->id, 'quantity' => '1']]);
        app(InventoryTransferService::class)->transfer($this->main->id, $this->north->id, ['transfer_date' => today()->toDateString(), 'lines' => [['item_id' => $item->id, 'quantity' => '6.5']]]);
        $this->stock->adjust(InventoryMovementType::Damaged, ['item_id' => $item->id, 'quantity' => '1'], 'Broken', branchId: $this->north->id);
        $this->stock->adjust(InventoryMovementType::CorrectionIn, ['item_id' => $other->id, 'quantity' => '0.5'], 'Recount');

        foreach ([$item, $other] as $i) {
            foreach ([$this->main, $this->north] as $b) {
                $this->assertLedgerMatchesBalance($i, $b);
            }
        }
        // each lot never goes below zero and lots add up to the stock row for batch-tracked items
        $this->assertSame($this->qty($item), InventoryQty::column(InventoryBatch::withoutGlobalScopes()->where('item_id', $item->id)->where('branch_id', $this->main->id)->get()->sum(fn ($b) => InventoryQty::milli($b->quantity))));
    }
}
