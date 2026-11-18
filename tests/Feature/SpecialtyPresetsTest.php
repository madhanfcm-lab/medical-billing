<?php

namespace Tests\Feature;

use App\Contracts\AppliesSpecialtyPresets;
use App\Enums\Specialty;
use App\Models\Organization;
use App\Services\SpecialtyPresetApplier;
use App\Services\SpecialtyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** B-2: specialty presets are configuration only, idempotent, tenant-scoped and never delete or overwrite. */
class SpecialtyPresetsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;

    private Organization $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Organization::query()->firstOrFail();
        $this->b = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true]);
        $this->app->bind(AppliesSpecialtyPresets::class, SpecialtyPresetApplier::class);
    }

    private function applier(): SpecialtyPresetApplier
    {
        return app(SpecialtyPresetApplier::class);
    }

    private function rows(string $table, Organization $o): int
    {
        return DB::table($table)->where('organization_id', $o->id)->count();
    }

    /** @return list<array{string}> */
    public static function specialties(): array
    {
        return array_map(fn (Specialty $s) => [$s->value], Specialty::cases());
    }

    #[DataProvider('specialties')]
    public function test_every_specialty_has_a_complete_preset_and_applies_cleanly(string $value): void
    {
        $preset = config('specialty_presets.'.$value);
        $this->assertNotEmpty($preset['departments']);
        $this->assertNotEmpty($preset['services']);
        $this->assertNotEmpty($preset['inventory_categories']);
        $this->assertNotEmpty($preset['website']['treatments']);
        $this->assertNotEmpty($preset['website']['schema_type']);
        foreach ($preset['services'] as $s) {
            $this->assertContains($s['category'], ['consultation', 'procedure', 'lab', 'pharmacy', 'other']);
            $this->assertGreaterThanOrEqual(0, $s['fee']);
        }

        $report = $this->applier()->applyAndReport($this->a, Specialty::from($value));

        $this->assertSame(count($preset['departments']), $report['departments']);
        $this->assertSame(count($preset['services']), $report['services']);
        $this->assertSame(count($preset['inventory_categories']), $report['inventory_categories']);
        $this->assertGreaterThanOrEqual(count($preset['expense_categories']), $report['expense_categories']);
        $this->assertSame(count($preset['services']), $this->rows('services', $this->a));
    }

    public function test_presets_are_configuration_only_no_business_records(): void
    {
        $this->applier()->apply($this->a, Specialty::Dental);

        foreach (['patients', 'visits', 'invoices', 'payments', 'doctors', 'employees', 'inventory_items', 'appointments', 'expenses', 'enquiries'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), "$table must stay empty");
        }
    }

    public function test_applying_twice_changes_nothing(): void
    {
        $this->applier()->apply($this->a, Specialty::Physiotherapy);
        $snapshot = [$this->rows('departments', $this->a), $this->rows('services', $this->a), $this->rows('inventory_categories', $this->a), $this->rows('expense_categories', $this->a)];

        $second = $this->applier()->applyAndReport($this->a, Specialty::Physiotherapy);

        $this->assertTrue($second['skipped']);
        $this->assertSame($snapshot, [$this->rows('departments', $this->a), $this->rows('services', $this->a), $this->rows('inventory_categories', $this->a), $this->rows('expense_categories', $this->a)]);
        $this->assertSame(['physiotherapy'], $this->applier()->applied($this->a));
    }

    public function test_edited_renamed_and_removed_rows_are_never_restored_or_overwritten(): void
    {
        $this->applier()->apply($this->a, Specialty::Dental);
        DB::table('services')->where('organization_id', $this->a->id)->where('name', 'Dental implant')->update(['default_price' => '41000.00']);
        DB::table('services')->where('organization_id', $this->a->id)->where('name', 'Tooth filling')->update(['name' => 'Filling (our name)']);
        DB::table('services')->where('organization_id', $this->a->id)->where('name', 'Teeth whitening')->update(['deleted_at' => now()]);
        DB::table('departments')->where('organization_id', $this->a->id)->where('name', 'Endodontics')->update(['is_active' => false]);
        $this->applier()->apply($this->a, Specialty::Dental);

        $this->assertSame('41000.00', number_format((float) DB::table('services')->where('organization_id', $this->a->id)->where('name', 'Dental implant')->value('default_price'), 2, '.', ''));
        $this->assertSame(1, DB::table('services')->where('organization_id', $this->a->id)->where('name', 'Filling (our name)')->count());
        $this->assertSame(0, DB::table('services')->where('organization_id', $this->a->id)->where('name', 'Tooth filling')->count(), 'the renamed row is not duplicated');

        // even if the marker were lost, rows are matched by name: an edited price and a removed row are still not touched
        DB::table('settings')->where('organization_id', $this->a->id)->where('key', SpecialtyPresetApplier::MARKER)->delete();
        Cache::flush();
        $this->applier()->apply($this->a, Specialty::Dental);
        $this->assertSame('41000.00', number_format((float) DB::table('services')->where('organization_id', $this->a->id)->where('name', 'Dental implant')->value('default_price'), 2, '.', ''));
        $this->assertSame(1, DB::table('services')->where('organization_id', $this->a->id)->where('name', 'Teeth whitening')->count());
        $this->assertSame(1, DB::table('services')->where('organization_id', $this->a->id)->where('name', 'Teeth whitening')->count());
        $this->assertNotNull(DB::table('services')->where('organization_id', $this->a->id)->where('name', 'Teeth whitening')->value('deleted_at'));
        $this->assertSame(0, (int) DB::table('departments')->where('organization_id', $this->a->id)->where('name', 'Endodontics')->value('is_active'));
    }

    public function test_it_never_deletes_existing_rows_and_keeps_a_clinics_own_services(): void
    {
        DB::table('services')->insert(['organization_id' => $this->a->id, 'name' => 'root canal treatment', 'category' => 'procedure', 'default_price' => '3500.00', 'gst_percent' => '0', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('services')->insert(['organization_id' => $this->a->id, 'name' => 'Our special', 'category' => 'other', 'default_price' => '10.00', 'gst_percent' => '0', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->applier()->apply($this->a, Specialty::Dental);

        $this->assertSame(1, DB::table('services')->where('organization_id', $this->a->id)->whereRaw('lower(name) = ?', ['root canal treatment'])->count());
        $this->assertSame('3500.00', number_format((float) DB::table('services')->where('organization_id', $this->a->id)->whereRaw('lower(name) = ?', ['root canal treatment'])->value('default_price'), 2, '.', ''));
        $this->assertSame(1, DB::table('services')->where('name', 'Our special')->count());
    }

    public function test_it_is_organization_scoped(): void
    {
        $this->applier()->apply($this->a, Specialty::EyeCare);

        $this->assertGreaterThan(0, $this->rows('services', $this->a));
        foreach (['services', 'departments', 'inventory_categories', 'expense_categories'] as $table) {
            $this->assertSame(0, $this->rows($table, $this->b), "$table leaked into another clinic");
        }
        $this->assertSame([], $this->applier()->applied($this->b));

        $this->applier()->apply($this->b, Specialty::Dermatology);   // the other clinic gets its own, independent of the first
        $this->assertSame(count(config('specialty_presets.dermatology.services')), $this->rows('services', $this->b));
        $this->assertSame(count(config('specialty_presets.eye_care.services')), $this->rows('services', $this->a));
    }

    public function test_a_second_specialty_adds_only_what_is_missing_and_default_expense_categories_are_not_duplicated(): void
    {
        $this->applier()->apply($this->a, Specialty::GeneralMedicine);
        $defaults = DB::table('expense_categories')->where('organization_id', $this->a->id)->where('is_default', true)->count();
        $this->applier()->apply($this->a, Specialty::Paediatrics);

        $this->assertSame($defaults, DB::table('expense_categories')->where('organization_id', $this->a->id)->where('is_default', true)->count());
        $this->assertSame(['general_medicine', 'paediatrics'], $this->applier()->applied($this->a));
        $this->assertSame(1, DB::table('services')->where('organization_id', $this->a->id)->where('name', 'Blood sugar test')->count());   // in both presets, added once
    }

    public function test_the_contract_binding_applies_presets_when_a_specialty_is_assigned(): void
    {
        app(SpecialtyService::class)->assign($this->b, Specialty::Ent);

        $this->assertSame(count(config('specialty_presets.ent.services')), $this->rows('services', $this->b));
        $this->assertSame('confirmed', $this->b->fresh()->specialty_state);
    }
}
