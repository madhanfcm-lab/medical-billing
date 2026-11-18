<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Patient;
use App\Models\User;
use App\Reports\ReportRegistry;
use App\Services\PatientTimeline;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** The drop-in extension points described in docs/MODULE_CONTRACT.md really pick up a module's files. */
class ModuleScaffoldTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $made = [];

    protected function tearDown(): void
    {
        foreach ($this->made as $file) {
            File::delete($file);
        }
        parent::tearDown();
    }

    private function make(string $path, string $contents): void
    {
        File::put($path, $contents);
        $this->made[] = $path;
    }

    public function test_a_module_can_add_a_menu_group_and_merge_into_an_existing_one(): void
    {
        $this->make(config_path('nav/zz_test.php'), "<?php return [['title' => 'Zed Module', 'items' => [['Zed Page', 'bi-star', 'dashboard', 'zed.*', 'dashboard.view']]], ['title' => 'Front desk', 'items' => [['Zed Desk Item', 'bi-star', 'dashboard', 'zed.*', 'dashboard.view']]]];");
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create()->assignRole('admin');

        $html = $this->actingAs($admin)->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('Zed Module', $html);
        $this->assertStringContainsString('Zed Page', $html);
        $this->assertStringContainsString('Zed Desk Item', $html);   // merged into the existing "Front desk" group
        $this->assertSame(1, substr_count($html, '>Front desk<'));  // ...not added as a second group
        $this->assertLessThan(strpos($html, 'How it works'), strpos($html, 'Zed Module'));   // new groups sit above the help link
    }

    public function test_a_module_can_declare_permissions_and_which_roles_get_them(): void
    {
        $this->make(database_path('seeders/permissions/zz_test.php'), "<?php return ['permissions' => ['zed.view', 'zed.manage'], 'roles' => ['receptionist' => ['zed.view']]];");
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertNotNull(Permission::findByName('zed.manage'));
        $this->assertTrue(User::factory()->create()->assignRole('admin')->can('zed.manage'));
        $rita = User::factory()->create()->assignRole('receptionist');
        $this->assertTrue($rita->can('zed.view'));
        $this->assertFalse($rita->can('zed.manage'));
        $this->assertFalse(User::factory()->create()->assignRole('doctor')->can('zed.view'));
    }

    public function test_a_module_can_register_routes_in_its_own_file(): void
    {
        $this->make(base_path('routes/modules/zz_test.php'), "<?php\nuse Illuminate\\Support\\Facades\\Route;\nRoute::middleware(['auth', 'active', 'branch'])->get('/zz-module-ping', fn () => 'pong')->name('zz.ping');");
        // Routes are read when the application boots. Do NOT reboot the app here: on MySQL a rebooted app is outside the test's
        // transaction and every row it writes would stay in the database. Load the module's route file onto the live router instead.
        app('router')->middleware('web')->group(base_path('routes/modules/zz_test.php'));   // like routes/web.php does for every module file
        app('router')->getRoutes()->refreshNameLookups();
        app('router')->getRoutes()->refreshActionLookups();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->get('/zz-module-ping')->assertRedirect('/login');   // really registered, and behind login
        $this->actingAs(User::factory()->create()->assignRole('admin'))->get('/zz-module-ping')->assertOk()->assertSee('pong');
    }

    public function test_a_module_can_declare_audit_types(): void
    {
        $this->make(config_path('audit_modules/zz_test.php'), "<?php return ['types' => ['zed_thing' => 'Zed thing'], 'morph' => ['zed_thing' => \\App\\Models\\Branch::class]];");
        $this->refreshApplication();

        $this->assertSame('Zed thing', ActivityLog::types()['zed_thing']);
        $this->assertSame('Invoice', ActivityLog::types()['invoice']);   // core types are still there
        $this->assertSame(Branch::class, Relation::getMorphedModel('zed_thing'));
    }

    public function test_a_module_can_ship_css_and_js_that_every_staff_page_loads(): void
    {
        $this->make(public_path('css/modules/zz_test.css'), '.zz{}');
        $this->make(public_path('js/modules/zz_test.js'), 'void 0;');
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->actingAs(User::factory()->create()->assignRole('admin'))->get('/dashboard')
            ->assertSee('css/modules/zz_test.css', false)->assertSee('js/modules/zz_test.js', false);
    }

    public function test_a_module_can_add_reports_and_timeline_events(): void
    {
        $this->make(app_path('Reports/ZzTestReport.php'), "<?php namespace App\\Reports; final class ZzTestReport extends DailyCollectionReport { public function key(): string { return 'zz-test'; } public function title(): string { return 'Zz Test Report'; } }");
        $this->make(config_path('report_modules/zz_test.php'), '<?php return [\\App\\Reports\\ZzTestReport::class];');
        $this->make(app_path('Services/ZzTimelineSource.php'), "<?php namespace App\\Services; use App\\Models\\Patient; use Illuminate\\Support\\Collection; final class ZzTimelineSource implements \\App\\Contracts\\PatientTimelineSource { public function events(Patient \$patient, int \$limit): Collection { return collect([PatientTimeline::makeEvent('zz', now(), now(), 'Zz timeline event', null, null, 'info', 'bi-star', null)]); } }");
        $this->make(config_path('timeline_modules/zz_test.php'), '<?php return [\\App\\Services\\ZzTimelineSource::class];');
        // no application reboot here: the registry and the timeline read their config folders on every call, and on MySQL a rebooted
        // application is outside the test's transaction (every row it writes would stay in the database)
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertArrayHasKey('zz-test', ReportRegistry::all());
        $this->assertArrayHasKey('daily-collection', ReportRegistry::all());   // the core reports are still listed
        $events = app(PatientTimeline::class)->for(Patient::factory()->create());
        // Phase 4's records source always adds the registration line, so the module's own event is checked on top of it.
        $this->assertContains('Zz timeline event', $events->pluck('title')->all());
        $this->assertCount(2, $events);
    }
}
