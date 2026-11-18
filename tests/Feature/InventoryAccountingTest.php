<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\ExpenseCategory;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryPurchase;
use App\Models\InventoryPurchaseReturn;
use App\Models\InventoryStock;
use App\Models\InventorySupplier;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Reports\ReportFilters;
use App\Reports\ReportRegistry;
use App\Services\ExpenseCategoryService;
use App\Services\InventoryAlertService;
use App\Services\InventoryCostMetrics;
use App\Services\InventoryPurchaseReturnService;
use App\Services\InventoryPurchaseService;
use App\Services\InventoryStockService;
use App\Services\InventoryTransferService;
use App\Services\InvoiceService;
use App\Services\ProfitLossService;
use App\Support\CurrentBranch;
use App\Support\InventoryQty;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Inventory accounting (PLAN section 6): the moving-average maths with the exact numbers of the 6.1 worked example, purchase returns,
 * usage reversals, the "Inventory cost" block of the billed profit and loss (and the untouched cash column), and the reconciliation.
 * Amounts in the comments are paise (as in the plan); the code uses rupees: 1.00 = 100 paise.
 */
class InventoryAccountingTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;

    private Branch $north;

    private InventorySupplier $supplier;

    private InventoryStockService $stock;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->main = Branch::main();
        $this->north = Branch::create(['name' => 'North Branch', 'code' => 'NOR', 'is_active' => true]);
        $this->supplier = InventorySupplier::create(['name' => 'Depot', 'is_active' => true]);
        $this->stock = app(InventoryStockService::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->admin);
    }

    // ------------------------------------------------------------------ helpers

    private function item(array $over = []): InventoryItem
    {
        static $n = 0;
        $n++;

        return InventoryItem::create($over + ['sku' => 'AC-'.$n, 'name' => 'Acc item '.$n, 'unit' => 'pcs', 'min_stock' => 0, 'cost_price' => 10, 'is_active' => true]);
    }

    private function buy(InventoryItem $item, string $qty, string $cost, string $date = '2026-11-02', ?Branch $branch = null, array $line = []): InventoryPurchase
    {
        return app(InventoryPurchaseService::class)->create([
            'supplier_id' => $this->supplier->id, 'purchase_date' => $date,
            'lines' => [['item_id' => $item->id, 'quantity' => $qty, 'unit_cost' => $cost] + $line],
        ], true, ($branch ?? $this->main)->id);
    }

    private function use(InventoryItem $item, string $qty, string $date, ?Branch $branch = null)
    {
        return $this->stock->usage([['item_id' => $item->id, 'quantity' => $qty]], $date, null, ($branch ?? $this->main)->id);
    }

    private function giveBack(InventoryPurchase $purchase, string $qty, string $date = '2026-11-06', string $reason = 'Damaged on arrival'): InventoryPurchaseReturn
    {
        return app(InventoryPurchaseReturnService::class)->create($purchase, [
            'return_date' => $date, 'reason' => $reason, 'lines' => [['purchase_item_id' => $purchase->items->first()->id, 'quantity' => $qty]],
        ]);
    }

    private function qty(InventoryItem $item, ?Branch $branch = null): string
    {
        return InventoryStock::withoutGlobalScopes()->where('item_id', $item->id)->where('branch_id', ($branch ?? $this->main)->id)->value('quantity') ?? '0.000';
    }

    private function value(InventoryItem $item, ?Branch $branch = null): string
    {
        return InventoryStock::withoutGlobalScopes()->where('item_id', $item->id)->where('branch_id', ($branch ?? $this->main)->id)->value('value') ?? '0.00';
    }

    private function orgValue(InventoryItem $item): int
    {
        return (int) InventoryStock::withoutGlobalScopes()->where('item_id', $item->id)->get()->sum(fn ($s) => to_paise($s->value));
    }

    /** @return array<string, mixed> */
    private function refuses(callable $do): string
    {
        try {
            $do();
        } catch (ValidationException $e) {
            return implode(' ', $e->errors()['stock'] ?? array_merge(...array_values($e->errors())));
        }
        $this->fail('Expected the operation to be refused.');
    }

    private function filters(string $from = '2026-11-01', string $to = '2026-11-30'): ReportFilters
    {
        return new ReportFilters(Carbon::parse($from), Carbon::parse($to));
    }

    private function in(?Branch $branch, callable $do): mixed
    {
        $current = app(CurrentBranch::class);
        $current->set($branch, $branch ?? $this->main);
        try {
            return $do();
        } finally {
            $current->clear();
        }
    }

    private function last(InventoryMovementType $type): InventoryMovement
    {
        return InventoryMovement::withoutGlobalScopes()->where('type', $type->value)->latest('id')->firstOrFail();
    }

    private function assertLedgerMatches(InventoryItem $item, Branch $branch): void
    {
        $rows = InventoryMovement::withoutGlobalScopes()->where('item_id', $item->id)->where('branch_id', $branch->id)->get();
        $this->assertSame(InventoryQty::column($rows->sum(fn ($m) => InventoryQty::milli($m->quantity))), $this->qty($item, $branch));
        $this->assertSame(from_paise($rows->sum(fn ($m) => to_paise($m->value_change))), $this->value($item, $branch));
    }

    /** The plan's opening position: step 1, two receipts at 100 and 120 paise. Returns [item, second purchase]. */
    private function twoReceipts(): array
    {
        $item = $this->item();
        $this->buy($item, '10', '1.00', '2026-11-02');
        $second = $this->buy($item, '10', '1.20', '2026-11-03');

        return [$item, $second];
    }

    // ------------------------------------------------------------------ PLAN 6.1 worked example, step by step

    public function test_worked_example_steps_one_to_six_with_the_exact_numbers(): void
    {
        // 1. Buy 10 @ 100, buy 10 @ 120 -> Q=20, V=2,200 (average 110)
        $item = $this->item();
        $this->buy($item, '10', '1.00', '2026-11-02');
        $second = $this->buy($item, '10', '1.20', '2026-11-03');
        $this->assertSame('20.000', $this->qty($item));
        $this->assertSame('22.00', $this->value($item));
        $this->assertSame('1.10', app(InventoryAlertService::class)->valuation()->firstWhere('item_id', $item->id)->avg_cost);

        // 2. Consume 5 -> value out 550 -> Q=15, V=1,650; consumption cost = 550
        $usage = $this->use($item, '5', '2026-11-05')->sole();
        $this->assertSame('-5.50', $usage->value_change);
        $this->assertSame('15.000', $this->qty($item));
        $this->assertSame('16.50', $this->value($item));
        $this->assertSame(550, app(InventoryCostMetrics::class)->cost($this->filters())['consumed']);

        // 3. Return 4 from the second purchase (cost 120): carrying 440, credit 480, difference +40 -> Q=11, V=1,210
        $return = $this->giveBack($second, '4');
        $this->assertSame('11.000', $this->qty($item));
        $this->assertSame('12.10', $this->value($item));
        $this->assertSame('4.80', $return->credit_value);
        $this->assertSame('4.40', $return->carrying_value);
        $this->assertSame('0.40', $return->price_difference);
        $row = $this->last(InventoryMovementType::PurchaseReturn);
        $this->assertSame('-4.000', $row->quantity);
        $this->assertSame('-4.40', $row->value_change);
        $this->assertSame('4.80', $row->credit_value, 'the credit value is stored on the ledger row');
        $this->assertSame('0.40', $row->price_difference, 'and so is the price difference');
        $this->assertSame($return->id, $row->return_id);
        $this->assertSame(40, app(InventoryCostMetrics::class)->cost($this->filters())['return_difference']);

        // 4. Reverse the usage of step 2 (550, quantity 5): Q=16, V=1,760; consumption cost becomes 0
        $reversal = $this->stock->reverseUsage($usage, 'Entered on the wrong chair', '2026-11-07');
        $this->assertSame(InventoryMovementType::UsageReversal, $reversal->type);
        $this->assertSame('5.50', $reversal->value_change);
        $this->assertSame('5.000', $reversal->quantity);
        $this->assertSame($usage->id, $reversal->reversal_of_id);
        $this->assertSame('16.000', $this->qty($item));
        $this->assertSame('17.60', $this->value($item));
        $cost = app(InventoryCostMetrics::class)->cost($this->filters());
        $this->assertSame(0, $cost['consumed']);
        $this->assertSame(550, $cost['usage_reversed']);

        // 5. Transfer 6 to branch B: out at 110 = 660 -> A: Q=10, V=1,100; B: Q=6, V=660; total 1,760; no P&L effect
        $before = app(InventoryCostMetrics::class)->cost($this->filters());
        app(InventoryTransferService::class)->transfer($this->main->id, $this->north->id, ['transfer_date' => '2026-11-08', 'lines' => [['item_id' => $item->id, 'quantity' => '6']]]);
        $this->assertSame('10.000', $this->qty($item));
        $this->assertSame('11.00', $this->value($item));
        $this->assertSame('6.000', $this->qty($item, $this->north));
        $this->assertSame('6.60', $this->value($item, $this->north));
        $this->assertSame(1760, $this->orgValue($item));
        $this->assertSame($before, app(InventoryCostMetrics::class)->cost($this->filters()), 'a transfer never reaches the inventory cost');

        // 6. Consume 10 at A: q = Q, so all remaining 1,100 goes -> Q=0, V=0 exactly
        $last = $this->use($item, '10', '2026-11-09')->sole();
        $this->assertSame('-11.00', $last->value_change);
        $this->assertSame('0.000', $this->qty($item));
        $this->assertSame('0.00', $this->value($item));

        foreach ([$this->main, $this->north] as $b) {
            $this->assertLedgerMatches($item, $b);
        }

        // the whole month: consumed 550 - 550 reversed + 1,100 = 1,100; price difference +40 lowers the cost: 1,060
        $cost = app(InventoryCostMetrics::class)->cost($this->filters());
        $this->assertSame(1100, $cost['consumed']);
        $this->assertSame(0, $cost['write_offs']);
        $this->assertSame(0, $cost['count_differences']);
        $this->assertSame(1060, $cost['total']);
        $memo = app(InventoryCostMetrics::class)->memo($this->filters());
        $this->assertSame(2200, $memo['purchased']);
        $this->assertSame(480, $memo['returns_credit']);
        $this->assertSame(0, $memo['opening']);
        $this->assertSame(660, $memo['closing'], 'only branch B still holds stock');
    }

    public function test_multiple_purchases_at_different_costs_blend_into_one_average(): void
    {
        [$item] = $this->twoReceipts();
        $this->assertSame('20.000', $this->qty($item));
        $this->assertSame('22.00', $this->value($item));
        $movements = InventoryMovement::withoutGlobalScopes()->where('item_id', $item->id)->orderBy('id')->get();
        $this->assertSame(['1.00', '1.20'], $movements->pluck('unit_cost')->all());
        $this->assertSame(['10.00', '12.00'], $movements->pluck('value_change')->all());
    }

    public function test_partial_consumption_takes_the_average_and_leaves_the_average_unchanged(): void
    {
        [$item] = $this->twoReceipts();
        $this->use($item, '5', '2026-11-05');
        $this->assertSame('16.50', $this->value($item));
        $this->assertSame('15.000', $this->qty($item));
        $this->assertSame('1.10', app(InventoryAlertService::class)->valuation()->firstWhere('item_id', $item->id)->avg_cost);
        $this->assertSame(550, app(InventoryCostMetrics::class)->cost($this->filters())['consumed']);
    }

    // ------------------------------------------------------------------ purchase returns

    public function test_partial_purchase_return_is_refused_above_the_line_and_above_the_stock(): void
    {
        [$item, $second] = $this->twoReceipts();
        $this->use($item, '5', '2026-11-05');

        // above the purchase line: the second purchase delivered 10
        $this->assertStringContainsString('Only 10 pcs', $this->refuses(fn () => $this->giveBack($second, '10.001')));
        $this->giveBack($second, '4');
        $this->assertSame('11.000', $this->qty($item));

        // 6 left on the line: 7 is refused with what is still possible
        $message = $this->refuses(fn () => $this->giveBack($second, '7'));
        $this->assertStringContainsString('Only 6 pcs', $message);
        $this->assertStringContainsString('already returned 4', $message);
        $this->assertSame('11.000', $this->qty($item), 'a refused return changes nothing');
        $this->assertSame(1, InventoryPurchaseReturn::withoutGlobalScopes()->count());
        $this->assertSame(1, InventoryMovement::withoutGlobalScopes()->where('type', 'purchase_return')->count());
    }

    public function test_a_return_after_consumption_is_limited_by_stock_on_hand_and_the_remainder_can_go(): void
    {
        [$item, $second] = $this->twoReceipts();
        $this->use($item, '18', '2026-11-05');   // 19.80 out at the average; Q=2, V=2.20
        $this->assertSame('2.000', $this->qty($item));
        $this->assertSame('2.20', $this->value($item));

        $this->assertStringContainsString('Only 2 pcs of '.$item->name.' is in stock', $this->refuses(fn () => $this->giveBack($second, '3')));
        $this->assertStringContainsString('has been used', $this->refuses(fn () => $this->giveBack($second, '2.5')));

        // the whole remainder: last-unit rule, all remaining value leaves; credit 2 x 120
        $return = $this->giveBack($second, '2');
        $this->assertSame('2.40', $return->credit_value);
        $this->assertSame('2.20', $return->carrying_value);
        $this->assertSame('0.20', $return->price_difference);
        $this->assertSame('0.000', $this->qty($item));
        $this->assertSame('0.00', $this->value($item));
    }

    public function test_negative_stock_setting_never_lets_a_return_exceed_the_stock(): void
    {
        [$item, $second] = $this->twoReceipts();
        Setting::setMany([InventoryStockService::SETTING_ALLOW_NEGATIVE => '1']);
        $this->use($item, '19', '2026-11-05');
        $this->assertStringContainsString('in stock', $this->refuses(fn () => $this->giveBack($second, '2')));
    }

    public function test_complete_depletion_leaves_value_exactly_zero_by_usage_and_by_a_full_return(): void
    {
        // usage: 3 @ 1.00 and 4 @ 1.01 (V=7.04, Q=7): the share of each partial outflow is rounded, the last one takes the rest
        $a = $this->item();
        $this->buy($a, '3', '1.00');
        $this->buy($a, '4', '1.01');
        $this->use($a, '3', '2026-11-05');
        $this->use($a, '3', '2026-11-05');
        $this->assertSame('1.000', $this->qty($a));
        $this->assertNotSame('0.00', $this->value($a));
        $this->use($a, '1', '2026-11-05');
        $this->assertSame('0.000', $this->qty($a));
        $this->assertSame('0.00', $this->value($a));
        $this->assertLedgerMatches($a, $this->main);

        // a return of the full remainder takes all that is left, whatever the rounding
        $b = $this->item();
        $purchase = $this->buy($b, '3', '1.00');
        $this->use($b, '1', '2026-11-05');
        $return = $this->giveBack($purchase, '2');
        $this->assertSame('2.00', $return->carrying_value);
        $this->assertSame('0.000', $this->qty($b));
        $this->assertSame('0.00', $this->value($b));
        $this->assertLedgerMatches($b, $this->main);
    }

    public function test_return_document_is_numbered_audited_and_tied_to_its_ledger_rows(): void
    {
        [, $second] = $this->twoReceipts();
        $return = $this->giveBack($second, '4');
        $this->assertMatchesRegularExpression('/^PRT-\d{4}-\d{5}$/', $return->return_number);
        $this->assertSame($this->main->id, $return->branch_id);
        $this->assertSame($this->admin->id, $return->created_by);
        $this->assertSame(1, $return->items->count());
        $this->assertSame($return->id, InventoryMovement::withoutGlobalScopes()->where('type', 'purchase_return')->sole()->return_id);
        $this->assertTrue(ActivityLog::query()->where('subject_type', 'inventory_purchase_return')->where('subject_id', $return->id)->exists(), 'the return is audited');

        $second2 = $this->giveBack($second, '1', '2026-11-07');
        $this->assertNotSame($return->return_number, $second2->return_number);
    }

    public function test_a_return_needs_a_received_purchase_a_reason_and_a_sane_date(): void
    {
        $item = $this->item();
        $ordered = app(InventoryPurchaseService::class)->create([
            'supplier_id' => $this->supplier->id, 'purchase_date' => '2026-11-02', 'lines' => [['item_id' => $item->id, 'quantity' => '5', 'unit_cost' => '2']],
        ], false, $this->main->id);
        $line = $ordered->items->first()->id;
        $svc = app(InventoryPurchaseReturnService::class);

        $this->assertStringContainsString('has not been received', $this->refuses(fn () => $svc->create($ordered, ['return_date' => '2026-11-03', 'reason' => 'x', 'lines' => [['purchase_item_id' => $line, 'quantity' => 1]]])));

        $received = $this->buy($item, '5', '2', '2026-11-05');
        $l = $received->items->first()->id;
        $this->assertStringContainsString('reason', $this->refuses(fn () => $svc->create($received, ['return_date' => '2026-11-06', 'reason' => ' ', 'lines' => [['purchase_item_id' => $l, 'quantity' => 1]]])));
        $this->assertStringContainsString('before the goods were received', $this->refuses(fn () => $svc->create($received, ['return_date' => '2026-11-04', 'reason' => 'late', 'lines' => [['purchase_item_id' => $l, 'quantity' => 1]]])));
        $this->assertStringContainsString('does not belong', $this->refuses(fn () => $svc->create($received, ['return_date' => '2026-11-06', 'reason' => 'x', 'lines' => [['purchase_item_id' => $line, 'quantity' => 1]]])));
        $this->assertStringContainsString('only once', $this->refuses(fn () => $svc->create($received, ['return_date' => '2026-11-06', 'reason' => 'x', 'lines' => [['purchase_item_id' => $l, 'quantity' => 1], ['purchase_item_id' => $l, 'quantity' => 1]]])));
        $this->assertSame(0, InventoryPurchaseReturn::withoutGlobalScopes()->count());
    }

    public function test_returning_from_a_lot_tracked_purchase_takes_that_lot(): void
    {
        $item = $this->item(['track_batches' => true, 'track_expiry' => true]);
        $first = $this->buy($item, '5', '1.00', '2026-11-02', null, ['batch_no' => 'A1', 'expiry_date' => '2027-06-30']);
        $this->buy($item, '5', '1.00', '2026-11-03', null, ['batch_no' => 'B2', 'expiry_date' => '2027-01-31']);
        $this->giveBack($first, '3');
        $a1 = InventoryBatch::withoutGlobalScopes()->where('batch_no', 'A1')->sole();
        $b2 = InventoryBatch::withoutGlobalScopes()->where('batch_no', 'B2')->sole();
        $this->assertSame('2.000', $a1->quantity, 'the returned goods came from their own lot, not the earliest expiry');
        $this->assertSame('5.000', $b2->quantity);
        $this->assertSame($a1->id, $this->last(InventoryMovementType::PurchaseReturn)->batch_id);
    }

    // ------------------------------------------------------------------ usage reversal

    public function test_usage_reversal_restores_the_original_value_once_and_the_average_blends(): void
    {
        [$item] = $this->twoReceipts();
        $usage = $this->use($item, '5', '2026-11-05')->sole();     // 5.50 out at average 1.10
        $this->buy($item, '10', '2.00', '2026-11-06');              // average moves: Q=25, V=36.50 (1.46)
        $this->assertSame('36.50', $this->value($item));

        $this->stock->reverseUsage($usage, 'Wrong item', '2026-11-07');
        // restored at the ORIGINAL value (5.50), not at today's average: Q=30, V=42.00 (the average blends to 1.40)
        $this->assertSame('30.000', $this->qty($item));
        $this->assertSame('42.00', $this->value($item));
        $this->assertSame('5.50', $this->last(InventoryMovementType::UsageReversal)->value_change);
        $this->assertSame('-5.50', $usage->fresh()->value_change, 'the original row is never edited');

        $this->assertStringContainsString('already been reversed', $this->refuses(fn () => $this->stock->reverseUsage($usage, 'Again', '2026-11-08')));
        $this->assertSame('42.00', $this->value($item));
        $this->assertSame(1, InventoryMovement::withoutGlobalScopes()->where('type', 'usage_reversal')->count());
    }

    public function test_only_usage_can_be_reversed_and_a_reason_and_a_date_are_required(): void
    {
        [$item] = $this->twoReceipts();
        $receipt = InventoryMovement::withoutGlobalScopes()->where('type', 'receipt')->first();
        $this->assertStringContainsString('Only a usage entry', $this->refuses(fn () => $this->stock->reverseUsage($receipt, 'x', '2026-11-08')));
        $usage = $this->use($item, '1', '2026-11-05')->sole();
        $this->assertStringContainsString('reason', $this->refuses(fn () => $this->stock->reverseUsage($usage, '  ', '2026-11-08')));
        $this->assertStringContainsString('before the usage', $this->refuses(fn () => $this->stock->reverseUsage($usage, 'x', '2026-11-04')));
        $this->assertSame(0, InventoryMovement::withoutGlobalScopes()->where('type', 'usage_reversal')->count());
    }

    public function test_the_reversal_flag_is_unique_in_the_database_as_a_backstop(): void
    {
        [$item] = $this->twoReceipts();
        $usage = $this->use($item, '1', '2026-11-05')->sole();
        $this->stock->reverseUsage($usage, 'Wrong', '2026-11-06');
        $this->expectException(QueryException::class);
        $reversal = InventoryMovement::withoutGlobalScopes()->where('type', 'usage_reversal')->sole();
        DB::table('inventory_movements')->insert(['organization_id' => $reversal->organization_id, 'branch_id' => $reversal->branch_id, 'item_id' => $item->id, 'type' => 'usage_reversal',
            'quantity' => '1.000', 'balance_after' => '1.000', 'occurred_on' => '2026-11-06', 'reversal_of_id' => $usage->id]);
    }

    public function test_reversing_a_lot_tracked_usage_restores_the_same_lot(): void
    {
        $item = $this->item(['track_batches' => true, 'track_expiry' => true]);
        $this->buy($item, '5', '1.00', '2026-11-02', null, ['batch_no' => 'A1', 'expiry_date' => '2027-06-30']);
        $usage = $this->use($item, '2', '2026-11-05')->sole();
        $this->assertSame('3.000', InventoryBatch::withoutGlobalScopes()->where('batch_no', 'A1')->value('quantity'));
        $reversal = $this->stock->reverseUsage($usage, 'Wrong', '2026-11-06');
        $this->assertSame('5.000', InventoryBatch::withoutGlobalScopes()->where('batch_no', 'A1')->value('quantity'));
        $this->assertSame($usage->batch_id, $reversal->batch_id);
        $this->assertLedgerMatches($item, $this->main);
    }

    // ------------------------------------------------------------------ transfers, write-offs, P&L

    public function test_a_transfer_keeps_the_organization_total_has_no_cost_and_blends_the_destination_average(): void
    {
        [$item] = $this->twoReceipts();
        $this->buy($item, '4', '2.00', '2026-11-04', $this->north);   // destination already holds 4 @ 2.00 = 8.00
        $before = app(InventoryCostMetrics::class)->cost($this->filters());
        $total = $this->orgValue($item);

        app(InventoryTransferService::class)->transfer($this->main->id, $this->north->id, ['transfer_date' => '2026-11-08', 'lines' => [['item_id' => $item->id, 'quantity' => '6']]]);

        $this->assertSame($total, $this->orgValue($item));
        $this->assertSame('6.60', InventoryMovement::withoutGlobalScopes()->where('type', 'transfer_in')->sole()->value_change);
        $this->assertSame('14.60', $this->value($item, $this->north), '8.00 + 6.60: the destination average blends (1.46)');
        $this->assertSame($before, app(InventoryCostMetrics::class)->cost($this->filters()));
        $this->assertSame(0, app(InventoryCostMetrics::class)->cost($this->filters())['total']);
    }

    public function test_write_offs_and_count_differences_are_costs_and_additions_are_not(): void
    {
        $item = $this->item();
        $this->buy($item, '20', '1.00');
        $this->stock->adjust(InventoryMovementType::Damaged, ['item_id' => $item->id, 'quantity' => '2'], 'Dropped', '2026-11-05', $this->main->id);          // 2.00
        $this->stock->adjust(InventoryMovementType::AdjustmentOut, ['item_id' => $item->id, 'quantity' => '1'], 'Lost', '2026-11-05', $this->main->id);         // 1.00
        $this->stock->adjust(InventoryMovementType::CorrectionOut, ['item_id' => $item->id, 'quantity' => '3'], 'Count short', '2026-11-06', $this->main->id);  // 3.00
        $this->stock->adjust(InventoryMovementType::CorrectionIn, ['item_id' => $item->id, 'quantity' => '1', 'unit_cost' => '1.00'], 'Count over', '2026-11-06', $this->main->id); // 1.00 back
        $this->stock->adjust(InventoryMovementType::AdjustmentIn, ['item_id' => $item->id, 'quantity' => '5', 'unit_cost' => '1.00'], 'Found', '2026-11-06', $this->main->id);   // not a cost

        $cost = app(InventoryCostMetrics::class)->cost($this->filters());
        $this->assertSame(0, $cost['consumed']);
        $this->assertSame(300, $cost['write_offs'], 'damaged 2.00 + removed 1.00');
        $this->assertSame(200, $cost['count_differences'], 'short 3.00 less over 1.00');
        $this->assertSame(500, $cost['total']);
        $this->assertSame(2000, app(InventoryCostMetrics::class)->memo($this->filters())['purchased'], 'only receipts count as stock purchased');
    }

    public function test_the_cost_follows_the_movement_date_and_the_period_window(): void
    {
        $item = $this->item();
        $this->buy($item, '20', '1.00', '2026-10-20');
        $this->use($item, '4', '2026-10-25');
        $this->use($item, '3', '2026-11-10');
        $this->use($item, '2', '2026-12-01');

        $nov = app(InventoryCostMetrics::class)->cost($this->filters('2026-11-01', '2026-11-30'));
        $this->assertSame(300, $nov['consumed']);
        $memo = app(InventoryCostMetrics::class)->memo($this->filters('2026-11-01', '2026-11-30'));
        $this->assertSame(1600, $memo['opening'], '20.00 bought less 4.00 used before November');
        $this->assertSame(1300, $memo['closing']);
        $this->assertSame(0, $memo['purchased']);
        $this->assertSame(300, app(InventoryCostMetrics::class)->cost($this->filters('2026-11-10', '2026-11-10'))['consumed'], 'a single day is a valid window');
        $this->assertSame(0, app(InventoryCostMetrics::class)->cost($this->filters('2026-11-11', '2026-11-30'))['consumed']);
    }

    private function bill(Branch $branch, string $date, int $price, int $paid): void
    {
        $this->in($branch, function () use ($date, $price, $paid) {
            $patient = Patient::factory()->create();
            $service = Service::factory()->create(['default_price' => $price, 'gst_percent' => 0]);
            app(InvoiceService::class)->create([
                'patient_id' => $patient->id, 'doctor_id' => null, 'invoice_date' => $date,
                'items' => [['service_id' => $service->id, 'quantity' => 1, 'unit_price' => $price, 'discount_amount' => 0, 'gst_percent' => 0]],
                'pay_amount' => $paid, 'pay_mode' => 'cash',
            ]);
        });
    }

    public function test_cash_column_is_unchanged_by_consumption_and_the_billed_column_carries_the_inventory_cost(): void
    {
        $this->bill($this->main, '2026-11-05', 1000, 400);
        [$item, $second] = $this->twoReceipts();
        $pnl = fn () => $this->in($this->main, fn () => app(ProfitLossService::class)->statement($this->filters()));

        $before = $pnl();
        $this->assertSame(0, $before['accrual']['inventory_cost']);
        $this->assertSame(100000, $before['accrual']['net']);
        $this->assertSame(40000, $before['cash']['net'], 'buying stock is an asset: no effect on either column');
        $this->assertSame(2200, $before['memo']['stock_purchased']);
        $this->assertSame(2200, $before['memo']['stock_closing']);

        $this->use($item, '5', '2026-11-05');
        $this->giveBack($second, '4');
        $after = $pnl();

        $this->assertSame($before['cash'], $after['cash'], 'consumption is not a payment: the cash column is identical');
        $this->assertSame(550 - 40, $after['accrual']['inventory_cost']);
        $this->assertSame(100000 - 510, $after['accrual']['net'], 'billed net = billed revenue - approved expenses - inventory cost');
        $this->assertSame(1210, $after['memo']['stock_closing']);
        $this->assertSame(480, $after['memo']['purchase_returns_credit']);
        $this->assertSame(550, $after['inventory']['consumed']);
        $this->assertSame(40, $after['inventory']['return_difference']);
        $this->assertSame($after['accrual']['inventory_cost'], $after['inventory']['total']);
    }

    public function test_per_branch_figures_add_up_to_the_organization_and_other_clinics_are_excluded(): void
    {
        [$item, $second] = $this->twoReceipts();
        $this->use($item, '5', '2026-11-05');
        $this->giveBack($second, '4');
        app(InventoryTransferService::class)->transfer($this->main->id, $this->north->id, ['transfer_date' => '2026-11-08', 'lines' => [['item_id' => $item->id, 'quantity' => '6']]]);
        $this->use($item, '2', '2026-11-09', $this->north);
        $this->stock->adjust(InventoryMovementType::Damaged, ['item_id' => $item->id, 'quantity' => '1'], 'Dropped', '2026-11-10', $this->north->id);

        // a different clinic with its own movements must never reach this clinic's figures
        $orgB = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $branchB = new Branch(['name' => 'Beta Main', 'code' => 'BM', 'is_active' => true]);
        $branchB->organization_id = $orgB->id;
        $branchB->save();
        $this->in($branchB, function () use ($branchB) {
            $itemB = InventoryItem::create(['sku' => 'B-1', 'name' => 'Beta item', 'unit' => 'pcs', 'min_stock' => 0, 'cost_price' => 10, 'is_active' => true]);
            $supplierB = InventorySupplier::create(['name' => 'Beta depot', 'is_active' => true]);
            app(InventoryPurchaseService::class)->create(['supplier_id' => $supplierB->id, 'purchase_date' => '2026-11-02', 'lines' => [['item_id' => $itemB->id, 'quantity' => '50', 'unit_cost' => '9.00']]], true, $branchB->id);
            $this->stock->usage([['item_id' => $itemB->id, 'quantity' => '10']], '2026-11-05', null, $branchB->id);
        });

        $metrics = app(InventoryCostMetrics::class);
        $a = $this->in($this->main, fn () => $metrics->cost($this->filters()));
        $b = $this->in($this->north, fn () => $metrics->cost($this->filters()));
        $all = $this->in(null, fn () => $metrics->cost($this->filters()));
        foreach (['consumed', 'consumed_gross', 'usage_reversed', 'write_offs', 'count_differences', 'return_difference', 'total'] as $k) {
            $this->assertSame($a[$k] + $b[$k], $all[$k], "organization {$k} is the sum of its branches");
        }
        $this->assertSame(550 + 220, $all['consumed']);
        $this->assertSame(110, $all['write_offs']);
        $this->assertSame(550 + 220 + 110 - 40, $all['total'], 'clinic B (usage 90.00) is not in it');

        $memoAll = $this->in(null, fn () => $metrics->memo($this->filters()));
        $memoA = $this->in($this->main, fn () => $metrics->memo($this->filters()));
        $memoB = $this->in($this->north, fn () => $metrics->memo($this->filters()));
        foreach (['purchased', 'opening', 'closing', 'returns_credit'] as $k) {
            $this->assertSame($memoA[$k] + $memoB[$k], $memoAll[$k], "organization {$k} is the sum of its branches");
        }
        $this->assertSame(2200, $memoAll['purchased']);
    }

    // ------------------------------------------------------------------ reconciliation

    /** A long mixed sequence on both branches touching every movement type. */
    private function longSequence(): array
    {
        [$item, $second] = $this->twoReceipts();
        $other = $this->item();
        $this->buy($other, '7', '3.33', '2026-11-02', $this->north);
        $this->buy($other, '5', '3.40', '2026-11-04', $this->main);
        $usage = $this->use($item, '5', '2026-11-05')->sole();
        $this->giveBack($second, '4');
        $this->stock->reverseUsage($usage, 'Wrong', '2026-11-07');
        app(InventoryTransferService::class)->transfer($this->main->id, $this->north->id, ['transfer_date' => '2026-11-08', 'lines' => [['item_id' => $item->id, 'quantity' => '6'], ['item_id' => $other->id, 'quantity' => '2']]]);
        app(InventoryTransferService::class)->transfer($this->north->id, $this->main->id, ['transfer_date' => '2026-11-09', 'lines' => [['item_id' => $other->id, 'quantity' => '3']]]);
        $this->stock->adjust(InventoryMovementType::Damaged, ['item_id' => $other->id, 'quantity' => '1'], 'Dropped', '2026-11-10', $this->north->id);
        $this->stock->adjust(InventoryMovementType::CorrectionOut, ['item_id' => $item->id, 'quantity' => '1'], 'Short', '2026-11-10', $this->north->id);
        $this->stock->adjust(InventoryMovementType::CorrectionIn, ['item_id' => $other->id, 'quantity' => '2', 'unit_cost' => '3.50'], 'Over', '2026-11-11', $this->main->id);
        $this->stock->adjust(InventoryMovementType::AdjustmentIn, ['item_id' => $item->id, 'quantity' => '4', 'unit_cost' => '1.25'], 'Found', '2026-11-11', $this->main->id);
        $this->stock->adjust(InventoryMovementType::AdjustmentOut, ['item_id' => $item->id, 'quantity' => '2'], 'Lost', '2026-11-12', $this->main->id);
        $this->use($other, '4', '2026-11-13', $this->main);
        $this->use($item, '5', '2026-11-14', $this->north);

        return [$item, $other];
    }

    private function reconciliation(string $from = '2026-11-01', string $to = '2026-11-30'): array
    {
        $result = ReportRegistry::find('inventory-reconciliation')->run($this->filters($from, $to));
        $table = collect($result->sections[0]->rows)->keyBy('line');
        $check = collect($result->sections[1]->rows)->keyBy('scope');

        return [$result, $table, $check];
    }

    public function test_reconciliation_equals_after_a_long_mixed_sequence_on_both_branches(): void
    {
        [$item, $other] = $this->longSequence();
        foreach ([$item, $other] as $i) {
            foreach ([$this->main, $this->north] as $b) {
                $this->assertLedgerMatches($i, $b);
            }
        }

        [$result, $t, $check] = $this->reconciliation();
        foreach (['All branches', 'Main Branch', 'North Branch'] as $scope) {
            $this->assertSame('Matches', $check[$scope]['result'], $scope);
            $this->assertSame('0.00', $check[$scope]['difference'], $scope);
        }

        // the closing value is the real stock value, and the clinic column is the sum of the branch columns on every line
        $stockValue = from_paise((int) InventoryStock::withoutGlobalScopes()->get()->sum(fn ($s) => to_paise($s->value)));
        $this->assertSame($stockValue, $t['Closing stock value (opening plus the lines above)']['total']);
        $this->assertSame($stockValue, $check['All branches']['stock']);
        foreach ($t as $line => $row) {
            $this->assertSame(
                from_paise(to_paise($row['b'.$this->main->id]) + to_paise($row['b'.$this->north->id])), $row['total'], "clinic total of '{$line}' is the sum of its branches",
            );
        }
        $this->assertSame('0.00', $t['Opening stock value']['total']);
        $this->assertSame('Matches', collect($result->summary)->firstWhere('label', 'Reconciliation')['value']);
    }

    public function test_reconciliation_works_for_any_range_including_one_that_ends_before_later_movements(): void
    {
        $this->longSequence();
        foreach ([['2026-11-06', '2026-11-09'], ['2026-11-10', '2026-11-30'], ['2026-11-01', '2026-11-04'], ['2026-12-01', '2026-12-31']] as [$from, $to]) {
            [, , $check] = $this->reconciliation($from, $to);
            $this->assertSame('0.00', $check['All branches']['difference'], "range {$from} to {$to}");
            $this->assertSame('Matches', $check['All branches']['result'], "range {$from} to {$to}");
        }
        [, $t] = $this->reconciliation('2026-11-06', '2026-11-09');
        $this->assertNotSame('0.00', $t['Opening stock value']['total'], 'a later range opens with the value already on the shelf');
    }

    public function test_reconciliation_flags_a_stock_table_that_disagrees_with_the_ledger(): void
    {
        [$item] = $this->longSequence();
        DB::table('inventory_stocks')->where('item_id', $item->id)->where('branch_id', $this->main->id)->update(['value' => DB::raw('value + 1.00')]);

        [$result, , $check] = $this->reconciliation();
        $this->assertSame('MISMATCH', $check['All branches']['result']);
        $this->assertSame('MISMATCH', $check['Main Branch']['result']);
        $this->assertSame('Matches', $check['North Branch']['result']);
        $this->assertSame('-1.00', $check['Main Branch']['difference']);
        $this->assertCount(3, $result->sections, 'the offending item is listed');
        $this->assertSame($item->name, $result->sections[2]->rows[0]['item']);
        $this->assertSame('MISMATCH', collect($result->summary)->firstWhere('label', 'Reconciliation')['value']);
    }

    public function test_reconciliation_report_is_registered_gated_and_exports(): void
    {
        $this->longSequence();
        $this->assertNotNull(ReportRegistry::find('inventory-reconciliation'));
        $doctor = User::factory()->create()->assignRole('doctor');
        $this->actingAs($doctor)->get('/reports/inventory-reconciliation')->assertForbidden();

        $this->actingAs($this->admin)->get('/reports/inventory-reconciliation?from=2026-11-01&to=2026-11-30')->assertOk()->assertSee('Stock value reconciliation')->assertSee('Matches');
        $this->actingAs($this->admin)->get('/reports/inventory-reconciliation/pdf?from=2026-11-01&to=2026-11-30')->assertOk();
    }

    // ------------------------------------------------------------------ P&L screens and exports

    public function test_profit_and_loss_screen_report_and_export_show_the_inventory_lines(): void
    {
        [$item, $second] = $this->twoReceipts();
        $this->use($item, '5', '2026-11-05');
        $this->giveBack($second, '4');

        $page = $this->actingAs($this->admin)->get('/expenses/profit-loss?preset=custom&from=2026-11-01&to=2026-11-30');
        $page->assertOk()->assertSee('Less: Inventory cost')->assertSee('Inventory consumed (net of reversals)')
            ->assertSee('Stock purchased in the period')->assertSee('Stock value at the end of the period')->assertSee('Purchase returns (supplier credit value)')
            ->assertSee('never changes the cash basis');

        $result = ReportRegistry::find('profit-loss')->run($this->filters());
        $rows = collect($result->sections[0]->rows)->keyBy('line');
        $inv = $rows['Less: Inventory cost (stock used; not a payment, so not in the cash basis)'];
        $this->assertNull($inv['cash'], 'the cash column has no inventory line');
        $this->assertSame('5.10', $inv['accrual']);
        $this->assertSame('-5.10', $result->sections[0]->totals['accrual']);
        $memo = collect($result->sections[1]->rows)->pluck('amount', 'item');
        $this->assertSame('22.00', $memo['Stock purchased in the period (value received; an asset, not a cost)']);
        $this->assertSame('4.80', $memo['Purchase returns (supplier credit value)']);

        $this->actingAs($this->admin)->get('/reports/profit-loss?from=2026-11-01&to=2026-11-30&XX')->assertOk();
        $this->actingAs($this->admin)->get('/reports/profit-loss/excel?from=2026-11-01&to=2026-11-30')->assertOk();
    }

    // ------------------------------------------------------------------ category rename, form warning, dashboard summary, schema

    public function test_new_clinics_get_the_renamed_default_category_and_nine_defaults(): void
    {
        $org = Organization::create(['name' => 'Gamma Clinic', 'max_branches' => 2, 'is_active' => true]);
        $this->assertSame(9, app(ExpenseCategoryService::class)->seedDefaults($org->id));
        $names = ExpenseCategory::withoutGlobalScopes()->where('organization_id', $org->id)->pluck('name')->all();
        $this->assertContains('Clinical supplies (not tracked in stock)', $names);
        $this->assertNotContains('Dental materials', $names);
        $this->assertSame('clinical-supplies-not-tracked-in-stock', ExpenseCategoryService::clinicalSuppliesSlug());
    }

    public function test_the_rename_migration_changes_only_the_untouched_default_and_is_idempotent(): void
    {
        $migration = require database_path('migrations/2027_01_05_100003_rename_dental_materials_expense_category.php');
        $orgs = [];
        foreach (['Untouched', 'Edited', 'NotDefault', 'Taken'] as $name) {
            $orgs[$name] = Organization::create(['name' => $name.' Clinic', 'max_branches' => 2, 'is_active' => true])->id;
        }
        $make = fn (int $org, string $name, string $slug, bool $default) => DB::table('expense_categories')->insertGetId([
            'organization_id' => $org, 'name' => $name, 'slug' => $slug, 'is_active' => true, 'is_default' => $default, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $untouched = $make($orgs['Untouched'], 'Dental materials', 'dental-materials', true);
        $edited = $make($orgs['Edited'], 'Dental consumables', 'dental-consumables', true);       // the clinic renamed it
        $custom = $make($orgs['NotDefault'], 'Dental materials', 'dental-materials', false);     // a category the clinic made itself
        $taken = $make($orgs['Taken'], 'Dental materials', 'dental-materials', true);
        $make($orgs['Taken'], 'Something', 'clinical-supplies-not-tracked-in-stock', false);   // the new slug is already in use there
        DB::table('expense_categories')->where('id', $untouched)->update(['is_active' => false]);
        $expense = DB::table('expense_categories')->where('id', $untouched)->first();

        $migration->up();
        $migration->up();   // idempotent

        $row = fn (int $id) => DB::table('expense_categories')->where('id', $id)->first();
        $this->assertSame('Clinical supplies (not tracked in stock)', $row($untouched)->name);
        $this->assertSame('clinical-supplies-not-tracked-in-stock', $row($untouched)->slug);
        $this->assertSame($expense->id, $row($untouched)->id, 'the category id (and so every expense) is kept');
        $this->assertEquals(0, $row($untouched)->is_active, 'its active flag is not touched');
        $this->assertSame('Dental consumables', $row($edited)->name);
        $this->assertSame('Dental materials', $row($custom)->name);
        $this->assertSame('Dental materials', $row($taken)->name, 'never creates a duplicate slug');

        $migration->down();
        $this->assertSame('Dental materials', $row($untouched)->name);
        $this->assertSame('dental-materials', $row($untouched)->slug);
    }

    public function test_the_expense_form_warns_when_the_supplies_category_is_chosen(): void
    {
        app(ExpenseCategoryService::class)->seedDefaults($this->main->organization_id);
        $html = $this->actingAs($this->admin)->get('/expenses/create')->assertOk()->getContent();
        $this->assertStringContainsString('id="suppliesWarning"', $html);
        $this->assertStringContainsString('Clinical supplies (not tracked in stock)', $html);
        $this->assertSame(1, substr_count($html, 'data-supplies="1"'), 'exactly the supplies category triggers the warning');
        $this->assertStringContainsString('would count it twice', $html);
    }

    public function test_the_dashboard_summary_is_exposed_by_the_alert_service(): void
    {
        $item = $this->item(['min_stock' => 5]);
        $this->buy($item, '3', '2.00');
        $summary = $this->in($this->main, fn () => app(InventoryAlertService::class)->summary());
        foreach (['items', 'low', 'expired', 'expiring', 'value', 'attention'] as $key) {
            $this->assertArrayHasKey($key, $summary);
        }
        $this->assertSame(1, $summary['low']);
        $this->assertSame('6.00', $summary['value']);
        $this->assertSame(1, $summary['attention']);
    }

    public function test_the_ledger_stays_append_only_and_the_new_types_have_the_right_direction(): void
    {
        $this->assertSame(-1, InventoryMovementType::PurchaseReturn->direction());
        $this->assertSame(1, InventoryMovementType::UsageReversal->direction());
        $this->assertArrayHasKey('purchase_return', InventoryMovementType::options());
        $this->assertArrayHasKey('usage_reversal', InventoryMovementType::options());
        $this->assertNotContains(InventoryMovementType::PurchaseReturn, InventoryMovementType::adjustments(), 'returns and reversals have their own screens, not the adjustment form');
        [$item] = $this->twoReceipts();
        $m = InventoryMovement::withoutGlobalScopes()->where('item_id', $item->id)->first();
        $this->expectException(\LogicException::class);
        $m->update(['reason' => 'edit']);
    }

    public function test_every_new_write_path_locks_the_stock_row_before_it_reads_or_creates(): void
    {
        // Static guard for the MySQL race rules (parallel-process checks are listed in the report): the return and reversal paths must go
        // through lockAll()/lockStock() (SELECT ... FOR UPDATE, create only when missing) before the limit checks.
        $returns = file_get_contents(app_path('Services/InventoryPurchaseReturnService.php'));
        $this->assertStringContainsString('lockForUpdate()', $returns);
        $this->assertLessThan(strpos($returns, 'returnable($locked)'), strpos($returns, 'lockAll($prepared, $branch)'), 'stock rows are locked before the limits are read');
        $this->assertLessThan(strpos($returns, 'lockAll($prepared, $branch)'), strpos($returns, 'lockForUpdate()'), 'the purchase row is locked first');
        $stock = file_get_contents(app_path('Services/InventoryStockService.php'));
        $reverse = substr($stock, strpos($stock, 'function reverseUsage'), 2600);
        $this->assertLessThan(strpos($reverse, "where('reversal_of_id'"), strpos($reverse, 'lockStock('), 'the stock row is locked before the once-only check');
    }
}
