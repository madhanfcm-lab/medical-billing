<?php

namespace Tests\Feature;

use App\Contracts\AppliesSpecialtyPresets;
use App\Enums\Specialty;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Setting;
use App\Models\User;
use App\Services\OrganizationService;
use App\Services\PlaceholderDetector;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CallsDataTables;
use Tests\Concerns\InsertsRawRows;
use Tests\TestCase;

/** PLAN section 4: the placeholder clinic is detected conservatively, re-checked live, and never counted as a customer. */
class PlaceholderDetectorTest extends TestCase
{
    use CallsDataTables, InsertsRawRows, RefreshDatabase;

    private Organization $org;

    private PlaceholderDetector $detector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->org = Organization::query()->firstOrFail();
        $this->detector = new PlaceholderDetector;
    }

    /** @return array<string, array{string}> */
    public static function evidenceTables(): array
    {
        return collect(PlaceholderDetector::EVIDENCE_TABLES)->mapWithKeys(fn ($t) => [$t => [$t]])->all();
    }

    public function test_a_pristine_post_migration_install_is_a_placeholder_and_unconfigured(): void
    {
        $this->assertSame('placeholder', $this->org->setup_state);
        $this->assertSame('unconfigured', $this->org->specialtyState());
        $this->assertNull($this->org->primary_specialty);
        $this->assertNull($this->detector->untouchedReason($this->org));
        $this->assertTrue($this->org->isPlaceholder());
        $this->assertSame(0, DB::table('organization_specialties')->count());
    }

    /** One generated test per listed table: a single row anywhere is evidence of use. */
    #[DataProvider('evidenceTables')]
    public function test_one_row_in_any_listed_table_makes_it_configured_for_good(string $table): void
    {
        if (! Schema::hasTable($table)) {
            $this->markTestSkipped("{$table} does not exist yet (added by a later wave).");
        }
        $this->rawRow($table, $this->org->id);

        $this->assertStringContainsString($table, (string) $this->detector->untouchedReason($this->org));
        $this->assertFalse($this->org->fresh()->isPlaceholder());
        $this->assertSame('configured', $this->org->fresh()->setup_state, 'the live re-check stores the switch');

        DB::table($table)->delete();   // even if the evidence disappears again it stays configured
        $this->assertFalse($this->org->fresh()->isPlaceholder());
    }

    public function test_every_table_with_organization_id_is_covered_so_a_future_table_cannot_be_forgotten(): void
    {
        $known = array_merge(
            PlaceholderDetector::EVIDENCE_TABLES, PlaceholderDetector::OTHER_RULE_TABLES, PlaceholderDetector::IGNORED_TABLES,
        );
        $missing = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (Schema::hasColumn($table, 'organization_id') && ! in_array($table, $known, true)) {
                $missing[] = $table;
            }
        }
        $this->assertSame([], $missing, 'Add these tables to PlaceholderDetector::EVIDENCE_TABLES (and the migration 2027_01_02_100001) or to IGNORED_TABLES: '.implode(', ', $missing));
    }

    public function test_the_migration_uses_the_same_lists_as_the_detector(): void
    {
        $migration = require base_path('database/migrations/2027_01_02_100001_add_setup_state_to_organizations.php');
        // the migration is history and still lists the six website_* tables (dropped later, so absent from the detector)
        $this->assertSame(PlaceholderDetector::EVIDENCE_TABLES, array_values(array_filter($migration::EVIDENCE_TABLES, fn (string $t) => ! str_starts_with($t, 'website_'))));
        $this->assertSame(PlaceholderDetector::CONFIG_TABLES_EMPTY, $migration::CONFIG_TABLES_EMPTY);
        $this->assertSame(PlaceholderDetector::SYSTEM_EXPENSE_CATEGORIES, $migration::SYSTEM_EXPENSE_CATEGORIES);
    }

    public function test_the_migration_marks_a_pristine_install_and_leaves_a_used_one_alone(): void
    {
        $migration = require base_path('database/migrations/2027_01_02_100001_add_setup_state_to_organizations.php');

        DB::table('organizations')->update(['setup_state' => 'configured']);
        $migration->up();
        $migration->up();   // twice: idempotent
        $this->assertSame('placeholder', DB::table('organizations')->value('setup_state'));

        DB::table('organizations')->update(['setup_state' => 'configured']);
        $this->rawRow('patients', $this->org->id);
        $migration->up();
        $this->assertSame('configured', DB::table('organizations')->value('setup_state'));
    }

    public function test_the_migration_down_drops_only_the_column(): void
    {
        $migration = require base_path('database/migrations/2027_01_02_100001_add_setup_state_to_organizations.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('organizations', 'setup_state'));
        $this->assertTrue(Schema::hasColumn('organizations', 'name'));
        $this->assertSame(1, DB::table('organizations')->count());
        $migration->up();   // and it comes back
        $this->assertTrue(Schema::hasColumn('organizations', 'setup_state'));
    }

    public function test_each_kind_of_change_makes_it_configured(): void
    {
        $cases = [
            'name changed' => fn () => $this->org->update(['name' => 'Smile Care']),
            'notes' => fn () => $this->org->update(['notes' => 'hello']),
            'trial' => fn () => $this->org->update(['trial_ends_at' => today()->addDays(5)]),
            'paid until' => fn () => $this->org->update(['paid_until' => today()->addMonth()]),
            'price' => fn () => $this->org->update(['price_per_branch' => 500]),
            'grace days' => fn () => $this->org->update(['grace_days' => 3]),
            'max branches' => fn () => $this->org->update(['max_branches' => 2]),
            'suspended' => fn () => $this->org->update(['is_active' => false]),
            'subdomain' => fn () => $this->org->update(['subdomain' => 'mine']),
            'a second branch' => function () {
                $b = new Branch(['name' => 'Second', 'code' => 'SEC', 'is_active' => true]);
                $b->organization_id = $this->org->id;
                $b->save();
            },
            'branch edited' => fn () => DB::table('branches')->where('organization_id', $this->org->id)->update(['address' => 'Road 1']),
            'branch renamed' => fn () => DB::table('branches')->where('organization_id', $this->org->id)->update(['name' => 'Front']),
            'a clinic login' => fn () => User::factory()->create(['organization_id' => $this->org->id]),
            'a payment from the clinic' => fn () => $this->rawRow('organization_payments', $this->org->id),
            'a subscription order' => fn () => $this->rawRow('subscription_orders', $this->org->id),
            'a non-default setting' => fn () => Setting::setMany(['invoice_prefix' => 'BILL'], $this->org->id),
            'a changed hospital name setting' => fn () => Setting::setMany(['hospital_name' => 'Renamed'], $this->org->id),
            'a custom service' => fn () => $this->rawRow('services', $this->org->id),
            'a department' => fn () => $this->rawRow('departments', $this->org->id),
            'an inventory category' => fn () => $this->rawRow('inventory_categories', $this->org->id),
            'a custom expense category' => fn () => $this->rawRow('expense_categories', $this->org->id, ['name' => 'Snacks', 'slug' => 'snacks']),
            'a second organization' => fn () => Organization::create(['name' => 'Beta', 'max_branches' => 1, 'is_active' => true]),
        ];

        foreach ($cases as $label => $change) {
            DB::beginTransaction();
            try {
                $change();
                $this->assertFalse($this->detector->looksUntouched($this->org->id), "{$label} must count as evidence");
            } finally {
                DB::rollBack();
            }
        }
        $this->assertTrue($this->detector->looksUntouched($this->org->id), 'rolled back: pristine again');
    }

    public function test_the_default_expense_categories_and_a_super_admin_are_not_evidence(): void
    {
        $this->assertGreaterThan(0, DB::table('expense_categories')->where('organization_id', $this->org->id)->count());
        User::factory()->create(['organization_id' => $this->org->id, 'is_super_admin' => true]);
        Setting::setMany(['hospital_name' => 'My Clinic'], $this->org->id);
        $this->assertTrue($this->detector->looksUntouched($this->org->id));
    }

    public function test_an_api_token_is_evidence(): void
    {
        $user = User::factory()->create(['organization_id' => $this->org->id, 'is_super_admin' => true]);
        $this->rawRow('api_tokens', null, ['user_id' => $user->id]);
        $this->assertSame('rows in api_tokens', $this->detector->untouchedReason($this->org));
    }

    public function test_adding_a_patient_flips_a_placeholder_to_configured_permanently(): void
    {
        $this->assertTrue($this->org->isPlaceholder());
        $patient = Patient::factory()->create();
        $this->assertSame($this->org->id, $patient->organization_id);

        $this->assertFalse($this->org->fresh()->isPlaceholder());
        $patient->forceDelete();
        $this->assertFalse($this->org->fresh()->isPlaceholder());
        $this->assertSame('configured', DB::table('organizations')->value('setup_state'));
    }

    public function test_a_placeholder_is_shown_with_a_badge_and_excluded_from_customer_counts(): void
    {
        $platform = User::factory()->create(['is_super_admin' => true, 'organization_id' => null]);
        $real = Organization::create(['name' => 'Real Clinic', 'max_branches' => 1, 'is_active' => true, 'trial_ends_at' => today()->subDays(30)]);
        // with a second organization the detector (rule 1: the only organization) no longer calls the first one a placeholder:
        $this->assertFalse($this->detector->looksUntouched($this->org->id));
        $real->delete();
        $this->assertTrue($this->detector->looksUntouched($this->org->id));

        $response = $this->actingAs($platform)->get(route('platform.organizations.index'))->assertOk();
        $this->assertSame(0, $response->viewData('summary')['customers']);
        $this->assertSame(1, $response->viewData('summary')['setup_pending']);
        $response->assertSee('Setup pending')->assertSee('Set up');

        $json = $this->dt(route('platform.organizations.index'), ['name', 'branches', 'plan', 'usage', 'last_seen', 'actions'])->assertOk()->json('data');
        $this->assertCount(1, $json);
        $this->assertStringContainsString('Setup pending', $json[0]['name']);
        $this->assertStringContainsString(route('platform.organizations.setup', $this->org), $json[0]['actions']);
        // never in the overdue or trial tabs
        $this->dt(route('platform.organizations.index'), ['name'], '', ['filter' => 'due'])->assertJsonCount(0, 'data');
        $this->dt(route('platform.organizations.index'), ['name'], '', ['filter' => 'trial'])->assertJsonCount(0, 'data');
    }

    public function test_a_configured_clinic_is_a_customer_and_has_no_badge(): void
    {
        $platform = User::factory()->create(['is_super_admin' => true, 'organization_id' => null]);
        Patient::factory()->create();

        $response = $this->actingAs($platform)->get(route('platform.organizations.index'))->assertOk();
        $this->assertSame(1, $response->viewData('summary')['customers']);
        $this->assertSame(0, $response->viewData('summary')['setup_pending']);
        $this->assertSame('configured', $this->org->fresh()->setup_state);
    }

    public function test_set_up_this_clinic_turns_the_placeholder_into_a_real_clinic(): void
    {
        $platform = User::factory()->create(['is_super_admin' => true, 'organization_id' => null]);

        $this->actingAs($platform)->get(route('platform.organizations.setup', $this->org))->assertOk()->assertSee('Set up this clinic');

        $this->actingAs($platform)->post(route('platform.organizations.setup.store', $this->org), [
            'clinic_name' => 'Sunrise Physio', 'specialty' => 'physiotherapy', 'branch_name' => 'Anna Nagar', 'branch_address' => '12 Main Road',
            'branch_phone' => '9800000000', 'branch_email' => 'branch@sunrise.test', 'admin_name' => 'Meera', 'email' => 'meera@sunrise.test', 'phone' => '9876543210', 'password' => 'secret-pass-1',
        ])->assertRedirect(route('platform.organizations.edit', $this->org))->assertSessionHas('handover');

        $org = $this->org->fresh();
        $this->assertSame('Sunrise Physio', $org->name);
        $this->assertSame('configured', $org->setup_state);
        $this->assertSame('confirmed', $org->specialty_state);
        $this->assertSame('physiotherapy', $org->primary_specialty);
        $this->assertTrue((bool) DB::table('organization_specialties')->where('organization_id', $org->id)->where('specialty', 'physiotherapy')->value('is_enabled'));
        $this->assertSame('Anna Nagar', DB::table('branches')->where('organization_id', $org->id)->value('name'));
        $admin = User::withoutGlobalScopes()->where('email', 'meera@sunrise.test')->firstOrFail();
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertSame($org->id, $admin->organization_id);
        $this->assertSame('Sunrise Physio', Setting::get('hospital_name', null, $org->id));
        $this->assertDatabaseHas('platform_activity', ['event' => 'setup', 'organization_id' => $org->id]);

        // and it cannot be set up a second time
        $this->actingAs($platform)->get(route('platform.organizations.setup', $org))->assertRedirect(route('platform.organizations.edit', $org));
        $this->actingAs($platform)->post(route('platform.organizations.setup.store', $org), [
            'clinic_name' => 'Again', 'specialty' => 'dental', 'branch_name' => 'x', 'admin_name' => 'x', 'email' => 'again@x.test',
        ])->assertSessionHasErrors('clinic_name');
        $this->assertSame('Sunrise Physio', $org->fresh()->name);
    }

    public function test_set_up_validates_and_is_for_the_platform_owner_only(): void
    {
        $platform = User::factory()->create(['is_super_admin' => true, 'organization_id' => null]);
        $admin = User::factory()->create()->assignRole('admin');

        $this->actingAs($admin)->get(route('platform.organizations.setup', $this->org))->assertForbidden();
        $this->actingAs($admin)->post(route('platform.organizations.setup.store', $this->org), [])->assertForbidden();

        $this->actingAs($platform)->post(route('platform.organizations.setup.store', $this->org), [])
            ->assertSessionHasErrors(['clinic_name', 'specialty', 'branch_name', 'admin_name', 'email']);
        $this->actingAs($platform)->post(route('platform.organizations.setup.store', $this->org), [
            'clinic_name' => 'X', 'specialty' => 'astrology', 'branch_name' => 'x', 'admin_name' => 'x', 'email' => 'x@x.test',
        ])->assertSessionHasErrors('specialty');
    }

    public function test_set_up_applies_presets_through_the_contract(): void
    {
        $spy = new class implements AppliesSpecialtyPresets
        {
            public array $calls = [];

            public function apply(Organization $organization, Specialty $specialty): void
            {
                $this->calls[] = [$organization->id, $specialty->value];
            }
        };
        $this->app->instance(AppliesSpecialtyPresets::class, $spy);

        app(OrganizationService::class)->setUp($this->org, [
            'clinic_name' => 'Eye Hub', 'branch_name' => 'Main', 'admin_name' => 'A', 'email' => 'a@eye.test', 'password' => 'password-123',
        ], Specialty::EyeCare);

        $this->assertSame([[$this->org->id, 'eye_care']], $spy->calls);
    }
}
