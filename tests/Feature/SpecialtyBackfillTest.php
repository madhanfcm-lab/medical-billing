<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Services\SpecialtyService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\InsertsRawRows;
use Tests\TestCase;

/** PLAN 5.1: existing organizations are classified from real usage, never blindly, and nothing is hidden before review. */
class SpecialtyBackfillTest extends TestCase
{
    use InsertsRawRows, RefreshDatabase;

    private function migration(): object
    {
        return require base_path('database/migrations/2027_01_02_100002_create_organization_specialties_and_backfill.php');
    }

    private function clinic(string $name = 'Clinic'): Organization
    {
        return Organization::create(['name' => $name, 'max_branches' => 1, 'is_active' => true]);   // setup_state defaults to configured
    }

    /** Forget any classification and run the backfill exactly as the migration does. */
    private function classify(Organization ...$orgs): void
    {
        foreach ($orgs as $o) {
            DB::table('organization_specialties')->where('organization_id', $o->id)->delete();
            DB::table('organizations')->where('id', $o->id)->update(['primary_specialty' => null, 'specialty_state' => null]);
        }
        $this->migration()->up();
    }

    /** @return array{state: ?string, primary: ?string, rows: array<string, array{bool, string}>} */
    private function outcome(Organization $o): array
    {
        $row = DB::table('organizations')->where('id', $o->id)->first();

        return [
            'state' => $row->specialty_state, 'primary' => $row->primary_specialty,
            'rows' => DB::table('organization_specialties')->where('organization_id', $o->id)->orderBy('specialty')->get()->mapWithKeys(fn ($r) => [$r->specialty => [(bool) $r->is_enabled, $r->source]])->all(),
        ];
    }

    private function assertDentalConfirmed(Organization $o, string $source): void
    {
        $this->assertSame(['state' => 'confirmed', 'primary' => 'dental', 'rows' => ['dental' => [true, $source]]], $this->outcome($o));
    }

    public function test_a_voided_finding_only_is_dental_confirmed_by_usage(): void
    {
        $o = $this->clinic();
        $this->rawRow('dental_findings', $o->id, ['voided_at' => now()->toDateTimeString(), 'void_reason' => 'mistake']);
        $this->classify($o);
        $this->assertDentalConfirmed($o, 'backfill_usage');
    }

    public function test_each_dental_record_table_counts(): void
    {
        foreach (['dental_plans', 'dental_notes', 'dental_attachments', 'dental_findings'] as $table) {
            $o = $this->clinic($table);
            $this->rawRow($table, $o->id);
            $this->classify($o);
            $this->assertDentalConfirmed($o, 'backfill_usage');
        }
    }

    public function test_dental_configuration_alone_is_confirmed_by_config(): void
    {
        $cases = [
            ['doctors', ['specialization' => 'Orthodontist']], ['doctors', ['specialization' => 'MDS Endodontics']],
            ['departments', ['name' => 'Dental']], ['services', ['name' => 'Root canal', 'category' => 'procedure']],
            ['services', ['name' => 'Consultation', 'category' => 'Dental care']], ['website_treatments', ['title' => 'Dental implants']],
        ];
        foreach ($cases as $i => [$table, $values]) {
            $o = $this->clinic("cfg{$i}");
            $this->rawRow($table, $o->id, $values);
            $this->classify($o);
            $this->assertDentalConfirmed($o, 'backfill_config');
        }
    }

    public function test_soft_deleted_dental_configuration_still_counts(): void
    {
        $o = $this->clinic();
        $this->rawRow('doctors', $o->id, ['specialization' => 'Dentist', 'deleted_at' => now()->toDateTimeString()]);
        $this->classify($o);
        $this->assertDentalConfirmed($o, 'backfill_config');
    }

    public function test_an_organization_in_use_without_dental_evidence_is_suggested_general_medicine_and_keeps_dental(): void
    {
        $o = $this->clinic();
        $this->rawRow('patients', $o->id);
        $this->rawRow('invoices', $o->id);
        $this->rawRow('doctors', $o->id, ['specialization' => 'Physician']);
        $this->classify($o);

        $this->assertSame([
            'state' => 'pending_review', 'primary' => 'general_medicine',
            'rows' => ['dental' => [true, 'backfill_unreviewed'], 'general_medicine' => [true, 'backfill_unreviewed']],
        ], $this->outcome($o));
        $service = new SpecialtyService;
        $this->assertTrue($service->allows($o, 'dental'));
        $this->assertSame(1, $service->pendingReviewCount());
    }

    public function test_the_pristine_placeholder_is_unconfigured_with_nothing_enabled_and_dental_reachable(): void
    {
        $placeholder = Organization::query()->firstOrFail();
        $this->assertSame('placeholder', $placeholder->setup_state);
        $this->classify($placeholder);

        $this->assertSame(['state' => 'unconfigured', 'primary' => null, 'rows' => []], $this->outcome($placeholder));
        $this->assertTrue((new SpecialtyService)->allows($placeholder, 'dental'));
    }

    public function test_one_organizations_records_never_enable_another(): void
    {
        $dental = $this->clinic('Dental clinic');
        $plain = $this->clinic('Plain clinic');
        $this->rawRow('dental_plans', $dental->id);
        $this->rawRow('patients', $plain->id);
        $this->classify($dental, $plain);

        $this->assertSame('confirmed', $this->outcome($dental)['state']);
        $this->assertSame('pending_review', $this->outcome($plain)['state']);
        $this->assertSame('general_medicine', $this->outcome($plain)['primary']);
    }

    public function test_running_the_migration_twice_changes_nothing(): void
    {
        $a = $this->clinic('A');
        $b = $this->clinic('B');
        $this->rawRow('dental_notes', $a->id);
        $this->rawRow('patients', $b->id);
        $this->classify($a, $b);
        $snapshot = [DB::table('organizations')->orderBy('id')->get()->all(), DB::table('organization_specialties')->orderBy('id')->get()->all()];

        $this->migration()->up();
        $this->migration()->up();

        $this->assertEquals($snapshot, [DB::table('organizations')->orderBy('id')->get()->all(), DB::table('organization_specialties')->orderBy('id')->get()->all()]);
    }

    public function test_an_organization_that_already_has_a_state_is_never_overwritten(): void
    {
        $o = $this->clinic();
        $this->rawRow('dental_plans', $o->id);   // would be classified dental...
        DB::table('organizations')->where('id', $o->id)->update(['specialty_state' => 'confirmed', 'primary_specialty' => 'ent']);

        $this->migration()->up();

        $this->assertSame(['state' => 'confirmed', 'primary' => 'ent', 'rows' => []], $this->outcome($o));
    }

    public function test_the_backfill_never_deletes_or_disables_anything(): void
    {
        $o = $this->clinic();
        $this->rawRow('patients', $o->id);
        $before = DB::table('patients')->count();
        $this->classify($o);

        $this->assertSame($before, DB::table('patients')->count());
        $this->assertSame(0, DB::table('organization_specialties')->where('is_enabled', false)->count());
    }

    public function test_down_removes_only_the_added_table_and_columns(): void
    {
        $o = $this->clinic();
        $this->rawRow('patients', $o->id);
        $this->classify($o);
        $organizations = DB::table('organizations')->count();

        $this->migration()->down();

        $this->assertFalse(Schema::hasTable('organization_specialties'));
        $this->assertFalse(Schema::hasColumn('organizations', 'primary_specialty'));
        $this->assertFalse(Schema::hasColumn('organizations', 'specialty_state'));
        $this->assertTrue(Schema::hasColumn('organizations', 'setup_state'));
        $this->assertSame($organizations, DB::table('organizations')->count());
        $this->assertSame(1, DB::table('patients')->count());

        $this->migration()->up();   // and up again re-classifies
        $this->assertSame('pending_review', $this->outcome($o)['state']);
    }

    public function test_the_migration_and_the_service_use_identical_evidence_lists(): void
    {
        $m = $this->migration();
        $this->assertSame(SpecialtyService::DENTAL_TERMS, $m::DENTAL_TERMS);
        $this->assertSame(SpecialtyService::SERVICE_EXTRA_TERMS, $m::SERVICE_EXTRA_TERMS);
        $this->assertSame(SpecialtyService::DENTAL_RECORD_TABLES, $m::DENTAL_RECORD_TABLES);
    }

    public function test_the_report_command_is_read_only_and_lists_pending_clinics(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $o = $this->clinic('Needs Review Clinic');
        $this->rawRow('patients', $o->id);
        $this->rawRow('doctors', $o->id, ['specialization' => 'Physiotherapist']);
        $this->classify($o);
        $before = [DB::table('organizations')->get()->all(), DB::table('organization_specialties')->get()->all()];

        $this->assertSame(0, Artisan::call('specialty:backfill-report'));
        $output = Artisan::output();
        $this->assertStringContainsString('1 clinic(s) need specialty review.', $output);
        $this->assertStringContainsString('Needs Review Clinic', $output);
        $this->assertStringContainsString('physiotherapy', $output);

        $this->assertEquals($before, [DB::table('organizations')->get()->all(), DB::table('organization_specialties')->get()->all()]);
    }

    public function test_the_report_command_with_nothing_pending(): void
    {
        $this->artisan('specialty:backfill-report')->expectsOutputToContain('0 clinic(s) need specialty review.')->assertSuccessful();
    }
}
