<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Wave C-1: grouped, collapsible, role-aware menu and a role-based dashboard. Nothing in the old menu may vanish. */
class UiPolishTest extends TestCase
{
    use RefreshDatabase;

    /** Every clinic-side menu entry (route name) the admin had before the polish pass, all specialties enabled. */
    private const OLD_ADMIN_MENU = [
        'analytics.financial', 'appointments.calendar', 'appointments.index', 'attendance.index', 'audit.index', 'branches.index', 'dashboard',
        'dental.plans.index', 'departments.index', 'doctors.index', 'emi-plans.dues', 'emi-plans.index', 'employees.index', 'enquiries.index',
        'expenses.categories.index', 'expenses.index', 'expenses.pnl', 'expenses.recurring.index', 'follow-ups.index', 'gst.index', 'help',
        'inventory.adjustments.create', 'inventory.alerts', 'inventory.categories.index', 'inventory.index', 'inventory.items.index',
        'inventory.movements.index', 'inventory.purchases.index', 'inventory.returns.index', 'inventory.settings.edit', 'inventory.suppliers.index',
        'inventory.transfers.index', 'inventory.usage.create', 'inventory.valuation', 'invoices.index', 'patients.index', 'payments.index',
        'payroll.index', 'payroll.my', 'payroll.structures.index', 'reports.index', 'salary-payments.index', 'services.index', 'settings.edit',
        'specialties.index', 'subscription.show', 'therapy.plans.index', 'users.index', 'visits.index', 'website.content', 'website.visitors',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function specialties(array $enabled): void
    {
        $org = Organization::query()->firstOrFail();
        DB::table('organizations')->where('id', $org->id)->update(['specialty_state' => 'confirmed', 'primary_specialty' => 'general_medicine', 'setup_state' => 'configured']);
        DB::table('organization_specialties')->where('organization_id', $org->id)->delete();
        foreach (array_merge(['general_medicine'], $enabled) as $s) {
            DB::table('organization_specialties')->insert(['organization_id' => $org->id, 'specialty' => $s, 'is_enabled' => true, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function menu(User $user): string
    {
        $html = $this->actingAs($user)->get('/dashboard')->assertOk()->getContent();
        preg_match('#<aside class="sidebar".*?</aside>\s*<script>.*?</script>#s', $html, $m);

        return $m[0] ?? '';
    }

    private function groupTitles(string $menu): array
    {
        preg_match_all('#class="nav-heading nav-group-toggle"[^>]*><span>([^<]+)</span>#', $menu, $m);

        return $m[1];
    }

    public function test_the_admin_keeps_every_old_menu_entry_with_all_specialties_enabled(): void
    {
        $this->specialties(['dental', 'physiotherapy']);
        $menu = $this->menu(User::factory()->create()->assignRole('admin'));

        foreach (self::OLD_ADMIN_MENU as $route) {
            $this->assertStringContainsString('href="'.route($route).'"', $menu, "menu lost: {$route}");
        }
    }

    public function test_groups_are_collapsible_labelled_and_remembered_per_user(): void
    {
        $this->specialties(['dental']);
        $admin = User::factory()->create()->assignRole('admin');
        $menu = $this->menu($admin);

        $this->assertStringContainsString('data-user="'.$admin->id.'"', $menu);
        $this->assertStringContainsString("localStorage.getItem(key)", $menu);
        $this->assertStringContainsString('localStorage.setItem(key', $menu);
        $this->assertStringContainsString('aria-expanded=', $menu);
        $this->assertSame(1, substr_count($menu, '>Front desk<'));
        // a long menu starts with the daily groups open and the rest folded
        $this->assertMatchesRegularExpression('#nav-group " data-group="front-desk"#', $menu);
        $this->assertMatchesRegularExpression('#nav-group is-collapsed" data-group="setup"#', $menu);
        $this->assertStringContainsString('id="navFilter"', $menu);
    }

    public function test_the_group_holding_the_current_page_is_open_and_the_page_is_marked(): void
    {
        $this->specialties([]);
        $html = $this->actingAs(User::factory()->create()->assignRole('admin'))->get('/settings')->assertOk()->getContent();
        preg_match('#<aside class="sidebar".*?</aside>\s*<script>.*?</script>#s', $html, $m);

        $this->assertMatchesRegularExpression('#nav-group " data-group="setup"#', $m[0]);
        $this->assertMatchesRegularExpression('#aria-current="page"\s+class="nav-item-link active"#', $m[0]);
    }

    public function test_hidden_specialty_entries_stay_hidden(): void
    {
        $this->specialties([]);   // general medicine only
        $menu = $this->menu(User::factory()->create()->assignRole('admin'));

        $this->assertStringNotContainsString('Dental plans', $menu);
        $this->assertStringNotContainsString('Therapy plans', $menu);
        $this->assertStringContainsString('Specialties', $menu);   // the admin's own settings entry is not specialty-gated
    }

    public function test_the_receptionist_sees_a_short_menu_with_every_group_open(): void
    {
        $this->specialties(['dental']);
        $menu = $this->menu(User::factory()->create()->assignRole('receptionist'));

        $this->assertSame(['Front desk', 'Clinical', 'Instalments', 'Inventory', 'Team'], $this->groupTitles($menu));   // inventory is a seeded module grant for this role
        $this->assertMatchesRegularExpression('#nav-group " data-group="front-desk"#', $menu);
        $this->assertMatchesRegularExpression('#nav-group " data-group="instalments"#', $menu);
        $this->assertMatchesRegularExpression('#nav-group is-collapsed" data-group="inventory"#', $menu);   // the rarely used group starts folded
        foreach (['Patients', 'Appointments', 'Calendar', 'Enquiries', 'Bills', 'Receipts', 'Follow-ups', 'EMI Dues', 'Attendance'] as $label) {
            $this->assertStringContainsString("<span>{$label}</span>", $menu);
        }
        foreach (['Settings', 'Users', 'Branches', 'Reports', 'Audit log', 'Payroll', 'Specialties', 'Expenses'] as $label) {
            $this->assertStringNotContainsString("<span>{$label}</span>", $menu, $label);
        }
    }

    public function test_the_doctor_sees_clinical_entries_only(): void
    {
        $this->specialties(['dental']);
        $menu = $this->menu(User::factory()->create()->assignRole('doctor'));

        $this->assertStringContainsString('<span>Visits</span>', $menu);
        $this->assertStringContainsString('<span>Dental plans</span>', $menu);
        $this->assertStringNotContainsString('<span>Receipts</span>', $menu);
        $this->assertStringNotContainsString('<span>Salary</span>', $menu);
        $this->assertStringNotContainsString('<span>Settings</span>', $menu);
        $this->assertLessThanOrEqual(24, substr_count($menu, 'class="nav-item-link'));
    }

    public function test_the_platform_owner_sees_the_platform_group_only_for_themselves(): void
    {
        $owner = new User(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'x', 'is_active' => true]);
        $owner->is_super_admin = true;
        $owner->save();
        $this->actingAs($owner);
        $menu = view('partials.sidebar')->render();

        foreach (['platform.organizations.index', 'platform.payments.index', 'platform.activity.index'] as $route) {
            $this->assertStringContainsString('href="'.route($route).'"', $menu);
        }
        $this->assertStringContainsString('>Platform<', $menu);

        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $this->assertStringNotContainsString('>Platform<', view('partials.sidebar')->render());
    }

    public function test_the_mobile_menu_has_a_toggle_and_an_off_canvas_drawer(): void
    {
        $html = $this->actingAs(User::factory()->create()->assignRole('admin'))->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('id="sidebarToggle"', $html);
        $this->assertStringContainsString('aria-label="Open menu"', $html);
        $css = file_get_contents(public_path('css/app.css'));
        $this->assertStringContainsString('.sidebar { transform: translateX(-100%)', $css);
        $this->assertStringContainsString('.nav-group.is-collapsed .nav-group-items { display: none; }', $css);
    }

    // ---- dashboard --------------------------------------------------------------------------------------------------

    public function test_the_admin_dashboard_shows_money_charts_and_attention_blocks(): void
    {
        $this->specialties([]);
        $html = $this->actingAs(User::factory()->create()->assignRole('admin'))->get('/dashboard')->assertOk()->getContent();

        foreach (["Today's collection", 'This month', 'Total outstanding', 'Collection · last 30 days', 'Needs attention', 'Overdue installments', 'Recent bills', 'Stock alerts', 'empty-action'] as $text) {
            $this->assertTrue(str_contains($html, $text) || str_contains($html, e($text)), $text);
        }
    }

    public function test_the_receptionist_dashboard_has_front_desk_blocks_but_no_charts_or_stock(): void
    {
        $this->specialties([]);
        $html = $this->actingAs(User::factory()->create()->assignRole('receptionist'))->get('/dashboard')->assertOk()->getContent();

        foreach (["Today's collection", 'Total outstanding', "Today's appointments", "Today's follow-ups", 'Overdue installments', 'Recent bills', 'Needs attention'] as $text) {
            $this->assertTrue(str_contains($html, $text) || str_contains($html, e($text)), $text);
        }
        $this->assertStringNotContainsString('Collection · last 30 days', $html);
        $this->assertStringNotContainsString('This month', $html);
        $this->assertStringContainsString('Stock alerts', $html);   // reception holds inventory.view in the seeded role
    }

    public function test_the_doctor_dashboard_has_patients_and_visits_but_no_money(): void
    {
        $this->specialties([]);
        $html = $this->actingAs(User::factory()->create()->assignRole('doctor'))->get('/dashboard')->assertOk()->getContent();

        foreach (["Today's patients", "Today's appointments", "Today's follow-ups", 'Missed follow-ups'] as $text) {
            $this->assertTrue(str_contains($html, $text) || str_contains($html, e($text)), $text);
        }
        foreach (['Today&#039;s collection', 'Total outstanding', 'This month', 'Collection · last 30 days', 'Overdue installments', 'Recent bills', 'Bills with a balance'] as $text) {
            $this->assertStringNotContainsString($text, $html, $text);
        }
    }

    public function test_the_stock_card_reports_low_stock_for_people_who_may_view_inventory(): void
    {
        $this->specialties([]);
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('No stock items yet')->assertSee('Add an item');

        InventoryItem::create(['sku' => 'GLV-M', 'name' => 'Gloves M', 'unit' => 'box', 'min_stock' => 5, 'cost_price' => 100, 'is_active' => true]);   // nothing in stock: below its minimum
        $page = $this->actingAs($admin)->get('/dashboard')->assertOk();
        $summary = app(\App\Services\InventoryAlertService::class)->summary();
        $this->assertSame(1, $summary['items']);
        $this->assertSame(1, $summary['low']);
        $page->assertSee('Items needing attention')->assertSee('1 low · 0 expired · 0 expiring soon')->assertDontSee('No stock items yet');
    }

    public function test_the_setup_guide_and_review_banner_render_only_when_they_should(): void
    {
        DB::table('organizations')->where('id', Organization::first()->id)->update(['setup_state' => 'configured']);
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('id="setup-guide"', false)->assertDontSee('specialty-review-banner', false);

        $this->actingAs(User::factory()->create()->assignRole('receptionist'))->get('/dashboard')->assertOk()->assertDontSee('id="setup-guide"', false);

        // the banner is for the platform owner only
        $second = Organization::create(['name' => 'Review Clinic', 'max_branches' => 1, 'is_active' => true]);
        DB::table('organizations')->where('id', $second->id)->update(['specialty_state' => 'pending_review']);
        $this->actingAs($admin);
        $this->assertSame('', trim(view('platform._review-banner')->render()));
        $owner = new User(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'x', 'is_active' => true]);
        $owner->is_super_admin = true;
        $owner->save();
        $this->actingAs($owner);
        $this->assertStringContainsString('specialty-review-banner', view('platform._review-banner')->render());
    }

    public function test_the_dashboard_includes_both_partials(): void
    {
        $src = file_get_contents(resource_path('views/dashboard/index.blade.php'));
        $this->assertStringContainsString("@include('dashboard._setup-guide')", $src);
        $this->assertStringContainsString("@include('platform._review-banner')", $src);
    }

    public function test_the_patient_page_links_to_therapy_plans_only_for_physiotherapy_clinics(): void
    {
        $patient = \App\Models\Patient::factory()->create();
        $admin = User::factory()->create()->assignRole('admin');

        $this->specialties([]);
        $this->actingAs($admin)->get(route('patients.show', $patient))->assertOk()->assertDontSee('Therapy plans');
        $this->specialties(['physiotherapy']);
        $this->actingAs($admin)->get(route('patients.show', $patient))->assertOk()->assertSee('Therapy plans')->assertSee('therapy-plans', false);
    }
}
