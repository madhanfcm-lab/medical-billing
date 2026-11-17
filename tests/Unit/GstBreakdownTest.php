<?php

namespace Tests\Unit;

use App\Services\GstBreakdown;
use App\Services\GstPeriod;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class GstBreakdownTest extends TestCase
{
    public function test_allocate_always_sums_exactly(): void
    {
        foreach ([[100, [1, 1, 1]], [1, [5, 5]], [7, [3, 3, 3, 1]], [0, [4, 4]], [50, [0, 0]]] as [$total, $w]) {
            $out = GstBreakdown::allocate($total, $w);
            $this->assertSame(array_sum($w) > 0 ? $total : 0, array_sum($out));
        }
    }

    public function test_intra_state_splits_in_half_with_odd_paisa_to_sgst(): void
    {
        $rows = (new GstBreakdown)->groups([['hsn' => '9993', 'rate' => '18', 'taxable' => 10005, 'tax' => 1801]], 0, 1801, GstBreakdown::INTRA);
        $this->assertSame([10005, 900, 901, 0, 1801], [$rows[0]['taxable'], $rows[0]['cgst'], $rows[0]['sgst'], $rows[0]['igst'], $rows[0]['tax']]);
    }

    public function test_inter_state_is_all_igst(): void
    {
        $rows = (new GstBreakdown)->groups([['hsn' => null, 'rate' => '12', 'taxable' => 10000, 'tax' => 1200]], 0, 1200, GstBreakdown::INTER);
        $this->assertSame([0, 0, 1200], [$rows[0]['cgst'], $rows[0]['sgst'], $rows[0]['igst']]);
    }

    public function test_bill_discount_scales_taxable_and_tax_and_reconciles(): void
    {
        // 1000 @18% + 1000 @0%, 10% bill discount: net taxable 1800; tax = 180 x 1800/2000 = 162
        $rows = (new GstBreakdown)->groups([
            ['hsn' => '9993', 'rate' => '18', 'taxable' => 100000, 'tax' => 18000],
            ['hsn' => '9993', 'rate' => '0', 'taxable' => 100000, 'tax' => 0],
        ], 20000, 16200, GstBreakdown::INTRA);
        $this->assertSame(180000, array_sum(array_column($rows, 'taxable')));
        $this->assertSame(16200, array_sum(array_column($rows, 'tax')));
        $this->assertSame(90000, $rows[0]['taxable']);
        $this->assertSame(16200, $rows[0]['tax']);
    }

    public function test_supply_type(): void
    {
        $this->assertSame(GstBreakdown::INTRA, GstBreakdown::supplyType(null, '29'));
        $this->assertSame(GstBreakdown::INTRA, GstBreakdown::supplyType('33', null));
        $this->assertSame(GstBreakdown::INTRA, GstBreakdown::supplyType('33', '33'));
        $this->assertSame(GstBreakdown::INTER, GstBreakdown::supplyType('33', '29'));
    }

    public function test_financial_year_periods(): void
    {
        $this->assertSame(2025, GstPeriod::financialYearOf(Carbon::parse('2026-03-31')));
        $this->assertSame(2026, GstPeriod::financialYearOf(Carbon::parse('2026-04-01')));
        $p = GstPeriod::make(['fy' => 2025]);
        $this->assertSame(['2025-04-01', '2026-03-31'], [$p->from->toDateString(), $p->to->toDateString()]);
        $this->assertCount(12, $p->months());
        $m = GstPeriod::make(['fy' => 2025, 'month' => 2]);
        $this->assertSame(['2026-02-01', '2026-02-28'], [$m->from->toDateString(), $m->to->toDateString()]);
        $this->assertSame('2025-04-01', GstPeriod::make(['fy' => 2025, 'month' => 4])->from->toDateString());
    }
}
