<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The branch and doctor columns that only the client website read are gone, and the migration that drops them is safe to repeat. */
class DropWebsiteColumnsTest extends TestCase
{
    use RefreshDatabase;

    private const BRANCH_COLUMNS = ['photo_path', 'landmark', 'maps_url', 'hours', 'facilities', 'whatsapp', 'show_on_website', 'slug', 'latitude', 'longitude', 'seo_title', 'seo_description', 'about', 'areas'];

    private const DOCTOR_COLUMNS = ['languages', 'bio', 'experience_years', 'photo_path', 'show_on_website', 'website_order'];

    private function migration(): object
    {
        return require database_path('migrations/2027_03_11_100000_drop_website_columns.php');
    }

    private function assertColumns(string $table, array $columns, bool $present): void
    {
        foreach ($columns as $column) {
            $this->assertSame($present, Schema::hasColumn($table, $column), "$table.$column");
        }
    }

    public function test_the_columns_are_gone_and_the_kept_ones_remain(): void
    {
        $this->assertColumns('branches', self::BRANCH_COLUMNS, false);
        $this->assertColumns('doctors', self::DOCTOR_COLUMNS, false);
        $this->assertColumns('branches', ['name', 'code', 'address', 'phone', 'email', 'is_active', 'organization_id'], true);
        $this->assertColumns('doctors', ['name', 'qualifications', 'consultation_fee', 'is_active', 'organization_id'], true);
        $this->assertFalse(Schema::hasIndex('branches', 'branches_organization_id_slug_unique'));
    }

    public function test_it_is_idempotent_and_reversible(): void
    {
        $migration = $this->migration();

        $migration->up();   // already clean: nothing happens
        $migration->up();
        $this->assertColumns('branches', self::BRANCH_COLUMNS, false);

        $migration->down();
        $this->assertColumns('branches', self::BRANCH_COLUMNS, true);
        $this->assertColumns('doctors', self::DOCTOR_COLUMNS, true);
        $this->assertTrue(Schema::hasIndex('branches', 'branches_organization_id_slug_unique'));
        $migration->down();   // twice is harmless
        $this->assertColumns('doctors', ['qualifications'], true);

        $migration->up();
        $this->assertColumns('branches', self::BRANCH_COLUMNS, false);
        $this->assertColumns('doctors', self::DOCTOR_COLUMNS, false);
        $this->assertColumns('doctors', ['qualifications'], true);
        $this->assertFalse(Schema::hasIndex('branches', 'branches_organization_id_slug_unique'));
    }

    public function test_doctors_and_branches_can_still_be_created_edited_and_deleted(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create(['organization_id' => Organization::query()->orderBy('id')->value('id')])->assignRole('admin');
        $admin->branches()->sync(Branch::query()->withoutGlobalScopes()->pluck('id')->all());
        $this->actingAs($admin);

        $this->post('/doctors', ['name' => 'Dr. Mehta', 'consultation_fee' => '300', 'qualifications' => 'MDS', 'is_active' => 1])->assertSessionHasNoErrors();
        $doctor = Doctor::where('name', 'Dr. Mehta')->firstOrFail();
        $this->assertSame('MDS', $doctor->qualifications);
        $this->get("/doctors/{$doctor->id}/edit")->assertOk();
        $this->put("/doctors/{$doctor->id}", ['name' => 'Dr. Mehta K', 'consultation_fee' => '350', 'qualifications' => 'BDS', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('BDS', $doctor->fresh()->qualifications);
        $this->delete("/doctors/{$doctor->id}")->assertSessionHasNoErrors();
        $this->assertNull(Doctor::find($doctor->id));

        $this->post('/branches', ['name' => 'South', 'code' => 'SO', 'address' => '1 Road', 'phone' => '0202222222', 'is_active' => 1])->assertSessionHasNoErrors();
        $branch = Branch::where('code', 'SO')->firstOrFail();
        $this->get("/branches/{$branch->id}/edit")->assertOk();
        $this->put("/branches/{$branch->id}", ['name' => 'South Wing', 'code' => 'SO', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('South Wing', $branch->fresh()->name);
    }
}
