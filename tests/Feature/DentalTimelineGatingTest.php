<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use App\Services\DentalTimelineSource;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsRawRows;
use Tests\TestCase;

/** A clinic without the Dental specialty has no dental pages, so the patient timeline must not link to them. */
class DentalTimelineGatingTest extends TestCase
{
    use InsertsRawRows, RefreshDatabase;

    private Organization $org;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->org = Organization::query()->firstOrFail();
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $this->patient = Patient::factory()->create();
        $this->rawRow('dental_findings', $this->org->id, ['patient_id' => $this->patient->id, 'tooth' => '11', 'condition' => 'caries', 'recorded_on' => today()->toDateString()]);
    }

    private function setState(string $state, array $enabled): void
    {
        DB::table('organization_specialties')->where('organization_id', $this->org->id)->delete();
        DB::table('organizations')->where('id', $this->org->id)->update(['specialty_state' => $state, 'primary_specialty' => 'general_medicine']);
        foreach ($enabled as $specialty => $on) {
            DB::table('organization_specialties')->insert(['organization_id' => $this->org->id, 'specialty' => $specialty, 'is_enabled' => $on, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_a_confirmed_clinic_without_dental_lists_no_dental_events(): void
    {
        $this->setState('confirmed', ['general_medicine' => true, 'dental' => false]);

        $this->assertCount(0, app(DentalTimelineSource::class)->events($this->patient, 10));
    }

    public function test_a_clinic_with_dental_still_lists_its_dental_events(): void
    {
        $this->setState('confirmed', ['dental' => true]);

        $this->assertGreaterThan(0, app(DentalTimelineSource::class)->events($this->patient, 10)->count());
    }

    public function test_an_unreviewed_clinic_keeps_its_dental_events(): void
    {
        $this->setState('pending_review', ['general_medicine' => true]);

        $this->assertGreaterThan(0, app(DentalTimelineSource::class)->events($this->patient, 10)->count());
    }
}
