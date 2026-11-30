<?php

namespace Tests\Feature;

use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Setting;
use App\Models\User;
use App\Models\Visit;
use App\Services\PharmacyService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Regression net for the whole staff application: every screen that needs no id in its address is opened as each kind of user, with pharmacy switched on and some
 * data present. A screen may refuse a user (403/404) or redirect, but it must never crash (5xx). Added in Phase E after the OPD work touched many modules.
 */
class AllScreensSmokeTest extends TestCase
{
    use RefreshDatabase;

    private const SKIP_PREFIXES = ['api/', 'platform/', 'patient/', 'portal/', 'webhooks/', 'razorpay', 'storage/', 'up', 'sanctum', 'livewire'];

    private const SKIP_CONTAINS = ['logout', 'impersonat', 'download', 'export', 'pdf', 'backup', 'stop-impersonating', 'two-factor', 'verify-email', 'email/verification'];

    /** @return list<string> */
    private function screens(): array
    {
        $uris = [];
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $uri = ltrim($route->uri(), '/');
            if ($uri === '' || str_contains($uri, '{')) {
                continue;
            }
            foreach (self::SKIP_PREFIXES as $p) {
                if (str_starts_with($uri, $p)) {
                    continue 2;
                }
            }
            foreach (self::SKIP_CONTAINS as $c) {
                if (str_contains($uri, $c)) {
                    continue 2;
                }
            }
            if (! in_array('auth', $route->gatherMiddleware(), true)) {
                continue;   // public pages are covered by their own tests
            }
            $uris[] = '/'.$uri;
        }
        sort($uris);

        return array_values(array_unique($uris));
    }

    public function test_no_staff_screen_crashes_for_any_role(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create()->assignRole('admin');
        $users = ['admin' => $admin];
        foreach (['receptionist', 'doctor', 'pharmacist', 'lab_technician'] as $role) {
            $users[$role] = User::factory()->create()->assignRole($role);
        }
        $dr = Doctor::factory()->create(['user_id' => $users['doctor']->id]);
        $patient = Patient::factory()->create();
        Visit::factory()->create(['patient_id' => $patient->id, 'doctor_id' => $dr->id]);
        $this->actingAs($admin);
        Setting::setMany([PharmacyService::SETTING_ENABLED => '1']);

        $screens = $this->screens();
        $this->assertGreaterThan(40, count($screens), 'the screen list is suspiciously short');

        $crashed = [];
        foreach ($users as $role => $user) {
            foreach ($screens as $uri) {
                $status = $this->actingAs($user)->get($uri)->status();
                if ($status >= 500) {
                    $crashed[] = "$role $uri → $status";
                }
            }
        }
        $this->assertSame([], $crashed, "These screens crashed:\n".implode("\n", $crashed));
    }

    public function test_the_new_screens_are_in_the_net_and_open_for_the_right_people(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $screens = $this->screens();
        foreach (['/pharmacy', '/investigations', '/investigations/catalogue', '/medicines', '/appointments/queue', '/invoices', '/inventory', '/dashboard', '/settings/roles', '/doctors'] as $must) {
            $this->assertContains($must, $screens, "$must is not covered by the smoke test");
        }
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin);
        Setting::setMany([PharmacyService::SETTING_ENABLED => '1']);
        foreach (['/pharmacy', '/investigations', '/investigations/catalogue', '/medicines', '/appointments/queue', '/invoices', '/inventory', '/dashboard', '/settings/roles', '/doctors'] as $uri) {
            $this->actingAs($admin)->get($uri)->assertOk();
        }
    }
}
