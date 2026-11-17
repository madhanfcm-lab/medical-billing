<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Models\Branch;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\InvoiceService;
use App\Support\CurrentBranch;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class GstReportsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-17 10:00:00', 'Asia/Kolkata'));
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->main = Branch::main();
        $this->admin = User::factory()->create()->assignRole('admin');
        Setting::setMany(['hospital_gstin' => '33ABCDE1234F1Z5'], $this->main->organization_id);   // Tamil Nadu (33)
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function in(Branch $branch, callable $do): mixed
    {
        $current = app(CurrentBranch::class);
        $current->set($branch, $branch);
        try {
            return $do();
        } finally {
            $current->clear();
        }
    }

    /** @param  list<array{price: int, gst: int|float, hsn?: ?string, discount?: int}>  $lines */
    private function bill(string $date, array $lines, ?string $state = null, ?Branch $branch = null, int $billDiscount = 0, ?string $name = null): Invoice
    {
        return $this->in($branch ?? $this->main, function () use ($date, $lines, $state, $billDiscount, $name) {
            $patient = Patient::factory()->create(array_filter(['state_code' => $state, 'name' => $name]));
            $items = [];
            foreach ($lines as $l) {
                $s = Service::factory()->create(['default_price' => $l['price'], 'gst_percent' => $l['gst'], 'hsn_sac' => $l['hsn'] ?? null]);
                $items[] = ['service_id' => $s->id, 'quantity' => 1, 'unit_price' => $l['price'], 'discount_amount' => $l['discount'] ?? 0, 'gst_percent' => $l['gst']];
            }

            return app(InvoiceService::class)->create([
                'patient_id' => $patient->id, 'invoice_date' => $date, 'items' => $items,
                'discount_type' => $billDiscount ? 'amount' : null, 'discount_value' => $billDiscount ?: null, 'discount_reason' => $billDiscount ? 'Loyal' : null,
            ]);
        });
    }

    private function csv(array $query, ?User $as = null): string
    {
        return $this->actingAs($as ?? $this->admin)->get(route('gst.csv', $query))->assertOk()->streamedContent();
    }

    /** @return list<list<string>> */
    private function rows(string $csv): array
    {
        return array_map('str_getcsv', array_values(array_filter(explode("\n", trim(substr($csv, 3))))));
    }

    public function test_hsn_and_state_are_snapshotted_and_totals_are_unchanged(): void
    {
        $inv = $this->bill('2026-11-10', [['price' => 1000, 'gst' => 18, 'hsn' => '9993']], '29');
        $this->assertSame('29', $inv->supply_state_code);
        $this->assertSame('9993', $inv->items->first()->hsn_sac);
        $this->assertSame('1180.00', $inv->grand_total);
        $this->assertSame('180.00', $inv->tax_amount);

        Service::query()->update(['hsn_sac' => '9954']);   // a later catalogue change must not touch the saved invoice
        $this->assertSame('9993', $inv->items()->first()->hsn_sac);
    }

    public function test_intra_state_report_splits_cgst_sgst(): void
    {
        $this->bill('2026-11-10', [['price' => 1000, 'gst' => 18, 'hsn' => '9993'], ['price' => 500, 'gst' => 0, 'hsn' => '9993']], '33');
        $r = $this->actingAs($this->admin)->get(route('gst.index', ['fy' => 2026]))->assertOk()->assertSee('Monthly GST summary')->assertSee('not a GST return');
        $r->assertSee('₹1,500.00')->assertSee('₹90.00')->assertSee('₹180.00')->assertSee('Intra-state (CGST+SGST)');
        $r->assertDontSee('Inter-state (IGST)');
    }

    public function test_inter_state_report_is_igst_only(): void
    {
        $inv = $this->bill('2026-11-10', [['price' => 1000, 'gst' => 18, 'hsn' => '9993']], '29');
        $rows = $this->rows($this->csv(['section' => 'invoices', 'fy' => 2026]));
        $row = collect($rows)->first(fn ($r) => $r[0] === $inv->invoice_number);
        // number, date, patient, place, supply, taxable, 0% value, cgst, sgst, igst, tax, total
        $this->assertSame('29 Karnataka', $row[3]);
        $this->assertSame('Inter-state (IGST)', $row[4]);
        $this->assertSame(['1000.00', '0.00', '0.00', '0.00', '180.00', '180.00', '1180.00'], array_slice($row, 5));
    }

    public function test_bill_discount_reduces_taxable_and_tax_and_reconciles_to_invoice_totals(): void
    {
        $inv = $this->bill('2026-11-10', [['price' => 1000, 'gst' => 18], ['price' => 1000, 'gst' => 0, 'discount' => 100]], '33', billDiscount: 190);
        // subtotal 1900, discount 190, tax = 180 x 1710/1900 = 162
        $this->assertSame('162.00', $inv->tax_amount);
        $this->assertSame('1872.00', $inv->grand_total);
        $rows = $this->rows($this->csv(['section' => 'register', 'fy' => 2026]));
        $total = end($rows);
        // number, date, patient, place, hsn, rate, taxable, cgst, sgst, igst, tax
        $this->assertSame(['1710.00', '81.00', '81.00', '0.00', '162.00'], array_slice($total, 6));
        $this->assertEqualsWithDelta((float) $inv->grand_total, (float) $total[6] + (float) $total[10], 0.001);
    }

    public function test_exempt_lines_and_missing_hsn_are_reported(): void
    {
        $this->bill('2026-11-10', [['price' => 700, 'gst' => 0]], '33');
        $this->actingAs($this->admin)->get(route('gst.index', ['fy' => 2026]))->assertSee('Tax-exempt / nil-rated lines')->assertSee('₹700.00')->assertSee('Not set');
    }

    public function test_financial_year_and_month_filters(): void
    {
        $this->bill('2026-03-31', [['price' => 1000, 'gst' => 18]], '33');   // FY 2025-26
        $this->bill('2026-04-01', [['price' => 2000, 'gst' => 18]], '33');   // FY 2026-27
        $a = $this->csv(['section' => 'monthly', 'fy' => 2025]);
        $b = $this->csv(['section' => 'monthly', 'fy' => 2026]);
        $this->assertStringContainsString('Mar 2026', $a);
        $this->assertStringContainsString('1000.00', $a);
        $this->assertStringNotContainsString('2000.00', $a);
        $this->assertStringContainsString('Apr 2026', $b);
        $this->assertStringNotContainsString('1000.00', $b);
        $this->assertStringContainsString('2000.00', $this->csv(['section' => 'invoices', 'fy' => 2026, 'month' => 4]));
        $custom = $this->csv(['section' => 'invoices', 'from' => '2026-03-01', 'to' => '2026-03-31']);
        $this->assertStringContainsString('1000.00', $custom);
        $this->assertStringNotContainsString('2000.00', $custom);
    }

    public function test_cancelled_invoices_are_excluded(): void
    {
        $inv = $this->bill('2026-11-10', [['price' => 1000, 'gst' => 18]], '33');
        app(InvoiceService::class)->cancel($inv, 'mistake', $this->admin);
        $this->assertSame(InvoiceStatus::Cancelled, $inv->fresh()->status);
        $this->assertStringNotContainsString($inv->invoice_number, $this->csv(['section' => 'invoices', 'fy' => 2026]));
        $this->actingAs($this->admin)->get(route('gst.index', ['fy' => 2026]))->assertSee('Cancelled (excluded)');
    }

    public function test_excel_export_has_real_rows(): void
    {
        $this->bill('2026-11-10', [['price' => 1000, 'gst' => 18, 'hsn' => '9993']], '33');
        $res = $this->actingAs($this->admin)->get(route('gst.excel', ['fy' => 2026]))->assertOk();
        $book = IOFactory::load($res->baseResponse->getFile()->getPathname());
        $this->assertSame(7, $book->getSheetCount());
        $values = collect($book->getSheet(6)->toArray(null, false, false))->flatten()->all();
        $this->assertContains(9993, $values);
        $this->assertTrue(in_array(180, $values, false));
        $this->assertTrue(in_array(90, $values, false));
    }

    public function test_csv_defuses_formula_names_and_rejects_unknown_section(): void
    {
        $this->bill('2026-11-10', [['price' => 100, 'gst' => 0]], '33', name: '=HYPERLINK("x")');
        $this->assertStringContainsString("'=HYPERLINK", $this->csv(['section' => 'invoices', 'fy' => 2026]));
        $this->actingAs($this->admin)->get(route('gst.csv', ['section' => 'nope']))->assertNotFound();
    }

    public function test_printable_invoice_shows_tax_breakdown_and_hsn(): void
    {
        $intra = $this->bill('2026-11-10', [['price' => 1000, 'gst' => 18, 'hsn' => '9993']], '33');
        $inter = $this->bill('2026-11-10', [['price' => 1000, 'gst' => 18, 'hsn' => '9993']], '29');
        $this->actingAs($this->admin)->get(route('invoices.print', $intra))->assertOk()->assertSee('Tax breakdown')->assertSee('CGST')->assertSee('SGST')->assertSee('HSN/SAC: 9993', false)->assertSee('₹90.00');
        $this->actingAs($this->admin)->get(route('invoices.print', $inter))->assertOk()->assertSee('IGST')->assertDontSee('CGST');
        $this->actingAs($this->admin)->get(route('invoices.show', $inter))->assertOk()->assertSee('Tax breakdown');
        $this->actingAs($this->admin)->get(route('invoices.pdf', $inter))->assertOk();
    }

    public function test_old_invoices_without_snapshots_report_as_intra_state(): void
    {
        $inv = $this->bill('2026-11-10', [['price' => 1000, 'gst' => 18]], '29');
        DB::table('invoices')->where('id', $inv->id)->update(['supply_state_code' => null]);
        DB::table('invoice_items')->where('invoice_id', $inv->id)->update(['hsn_sac' => null]);
        $this->actingAs($this->admin)->get(route('gst.index', ['fy' => 2026]))->assertOk()->assertSee('Intra-state (CGST+SGST)')->assertDontSee('Inter-state (IGST)');
    }

    public function test_service_hsn_validation_and_patient_state(): void
    {
        $base = ['name' => 'Scaling', 'category' => 'procedure', 'default_price' => 500, 'gst_percent' => 0, 'is_active' => 1];
        $this->actingAs($this->admin)->post(route('services.store'), $base + ['hsn_sac' => '99'])->assertSessionHasErrors('hsn_sac');
        $this->actingAs($this->admin)->post(route('services.store'), $base + ['hsn_sac' => '9993'])->assertSessionHasNoErrors();
        $this->assertSame('9993', Service::where('name', 'Scaling')->value('hsn_sac'));
        $this->actingAs($this->admin)->get(route('services.create'))->assertSee('HSN / SAC code');
        $this->actingAs($this->admin)->get(route('patients.create'))->assertSee('State (for GST place of supply)');
    }

    public function test_permissions(): void
    {
        foreach (['receptionist', 'doctor'] as $role) {
            $u = User::factory()->create()->assignRole($role);
            $this->actingAs($u)->get(route('gst.index'))->assertForbidden();
            $this->actingAs($u)->get(route('gst.excel'))->assertForbidden();
            $this->actingAs($u)->get(route('gst.csv', 'invoices'))->assertForbidden();
        }
        $viewer = User::factory()->create()->assignRole('receptionist');
        $viewer->givePermissionTo('gst.view');
        $this->actingAs($viewer)->get(route('gst.index'))->assertOk()->assertDontSee('Excel workbook');
        $this->actingAs($viewer)->get(route('gst.excel'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('gst.index'))->assertOk()->assertSee('Excel workbook');
        auth()->logout();
        $this->get(route('gst.index'))->assertRedirect();
    }

    public function test_branch_and_organization_isolation(): void
    {
        $north = Branch::create(['name' => 'North', 'code' => 'NOR', 'address' => 'x', 'phone' => '1', 'is_active' => true]);
        $inMain = $this->bill('2026-11-10', [['price' => 1000, 'gst' => 18]], '33');
        $inNorth = $this->bill('2026-11-11', [['price' => 3000, 'gst' => 18]], '33', $north);

        $org = Organization::create(['name' => 'Beta', 'max_branches' => 1, 'is_active' => true]);
        $bb = new Branch(['name' => 'Beta Main', 'code' => 'MAIN', 'is_active' => true]);
        $bb->organization_id = $org->id;
        $bb->save();
        $this->bill('2026-11-12', [['price' => 7000, 'gst' => 18]], '33', $bb);

        $all = $this->csv(['section' => 'invoices', 'fy' => 2026, 'branch' => 'all']);
        $this->assertStringContainsString($inMain->invoice_number, $all);
        $this->assertStringContainsString($inNorth->invoice_number, $all);
        $this->assertStringNotContainsString('7000.00', $all);

        $mainOnly = $this->csv(['section' => 'invoices', 'fy' => 2026, 'branch' => $this->main->id]);
        $this->assertStringContainsString('1000.00', $mainOnly);
        $this->assertStringNotContainsString('3000.00', $mainOnly);

        $this->actingAs($this->admin)->get(route('gst.index', ['branch' => $bb->id]))->assertForbidden();
    }
}
