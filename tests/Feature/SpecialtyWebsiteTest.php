<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\WebsiteTreatment;
use App\Services\WebsiteContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesClinicAddress;
use Tests\TestCase;

/** B-2: the public website takes its wording, treatments and schema.org type from the clinic's primary specialty. */
class SpecialtyWebsiteTest extends TestCase
{
    use UsesClinicAddress;
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::query()->firstOrFail();
        Setting::setMany(['hospital_name' => 'Test Clinic'], $this->org->id);
    }

    private function specialty(?string $key, string $state = 'confirmed'): void
    {
        DB::table('organizations')->where('id', $this->org->id)->update(['primary_specialty' => $key, 'specialty_state' => $key ? $state : 'unconfigured']);
    }

    /** @return array<string, array{string, string, string, string}> specialty, schema type, a treatment title, a word that must not appear */
    public static function cases(): array
    {
        return [
            'dental' => ['dental', 'Dentist', 'Root canal treatment', 'physiotherapist'],
            'physiotherapy' => ['physiotherapy', 'Physiotherapy', 'Back and neck pain', 'dentist'],
            'eye_care' => ['eye_care', 'Optician', 'Comprehensive eye examination', 'dentist'],
            'dermatology' => ['dermatology', 'Dermatology', 'Acne and acne scars', 'dentist'],
            'general_medicine' => ['general_medicine', 'MedicalClinic', 'Diabetes and blood pressure care', 'dentist'],
            'ent' => ['ent', 'MedicalClinic', 'Sinus and nose problems', 'dentist'],
            'orthopaedics' => ['orthopaedics', 'MedicalClinic', 'Fractures and injuries', 'dentist'],
            'paediatrics' => ['paediatrics', 'MedicalClinic', 'Vaccination', 'dentist'],
            'gynaecology' => ['gynaecology', 'MedicalClinic', 'Pregnancy and antenatal care', 'dentist'],
            'custom' => ['custom', 'MedicalClinic', 'Consultation', 'dentist'],
        ];
    }

    #[DataProvider('cases')]
    public function test_each_specialty_gets_its_own_content_and_schema_type(string $key, string $type, string $treatment, string $forbidden): void
    {
        $this->specialty($key);

        $home = $this->get('/')->assertOk()->assertSee('"@type":"'.$type.'"', false)->assertSee($treatment);
        $this->assertStringNotContainsStringIgnoringCase($forbidden, $home->getContent());
        $this->get('/treatments')->assertOk()->assertSee($treatment);
        foreach (['/about', '/team', '/book', '/blog', '/technology', '/patient-resources', '/contact'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_no_dental_wording_or_invented_place_for_a_clinic_without_a_specialty(): void
    {
        $this->specialty(null);

        $full = $this->get('/')->assertOk()->assertSee('"@type":"MedicalClinic"', false)->getContent();
        // the page body and the JSON-LD are B-2's; the shared layout shell (A-1's) still carries a few fixed strings, see the report
        $content = substr($full, (int) strpos($full, '<script type="application/ld+json">'), 4000).substr($full, (int) strpos($full, '<main'), (int) strpos($full, '</main>') - (int) strpos($full, '<main'));
        foreach (['dentist', 'dental', 'teeth', 'tooth', 'Kundrathur', 'Chennai', 'Harya', 'Tamil Nadu'] as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $content, "$word must not appear");
        }
        $this->assertStringNotContainsString('<h1>Clinic in', $content);
    }

    public function test_an_unreviewed_clinic_with_dental_on_keeps_the_dental_starter_site(): void
    {
        $this->specialty('general_medicine', 'pending_review');
        DB::table('organization_specialties')->insert(['organization_id' => $this->org->id, 'specialty' => 'dental', 'is_enabled' => true, 'source' => 'backfill_unreviewed', 'created_at' => now(), 'updated_at' => now()]);

        $this->get('/treatments')->assertOk()->assertSee('Root canal treatment');
        $this->get('/')->assertSee('"@type":"Dentist"', false);
    }

    public function test_content_the_clinic_edited_always_wins_over_the_preset(): void
    {
        $this->specialty('physiotherapy');
        Setting::setMany(['site_tagline' => 'Our own tagline', 'site_intro' => 'Our own intro', 'site_location' => 'Pune, Maharashtra'], $this->org->id);
        WebsiteTreatment::create(['slug' => 'our-own', 'title' => 'Our own treatment', 'icon' => 'bi-bandaid', 'summary' => 'Summary', 'sort_order' => 1, 'is_active' => true, 'organization_id' => $this->org->id]);

        $page = $this->get('/')->assertOk()->assertSee('Our own tagline')->assertSee('Our own intro')->assertSee('Our own treatment');
        $page->assertSee('<h1>Physiotherapy clinic in Pune, Maharashtra</h1>', false);
        $this->assertStringNotContainsString('Back and neck pain', $page->getContent());
    }

    public function test_changing_the_specialty_does_not_touch_content_already_saved(): void
    {
        $this->specialty('dental');
        WebsiteTreatment::create(['slug' => 'kept', 'title' => 'Kept page', 'icon' => 'bi-bandaid', 'summary' => 'S', 'sort_order' => 1, 'is_active' => true, 'organization_id' => $this->org->id]);
        Setting::setMany(['site_about' => 'Written by the clinic.'], $this->org->id);

        $this->specialty('dermatology');

        $this->assertSame(1, WebsiteTreatment::withoutGlobalScopes()->count());
        $this->get('/about')->assertOk()->assertSee('Written by the clinic.');
        $this->get('/treatments')->assertSee('Kept page');
    }

    public function test_starter_treatments_and_faqs_follow_the_specialty(): void
    {
        $this->specialty('eye_care');
        $site = new WebsiteContent($this->org->id);

        $this->assertSame('eye_care', $site->specialty()->value);
        $this->assertSame(count(config('specialty_presets.eye_care.website.treatments')), count($site->starterTreatments()));
        $this->get('/treatments/comprehensive-eye-examination')->assertOk()->assertSee('FAQPage', false)->assertSee('How long does it take?');
    }

    public function test_two_clinics_never_share_wording(): void
    {
        $this->specialty('dental');
        $beta = Organization::create(['name' => 'Beta', 'max_branches' => 1, 'is_active' => true]);
        DB::table('organizations')->where('id', $beta->id)->update(['primary_specialty' => 'physiotherapy', 'specialty_state' => 'confirmed']);

        $this->assertSame('dental', (new WebsiteContent($this->org->id))->specialty()->value);
        $this->assertSame('physiotherapy', (new WebsiteContent($beta->id))->specialty()->value);
    }

    public function test_the_branch_page_title_uses_the_specialty_not_dental(): void
    {
        $this->specialty('physiotherapy');
        $branch = Branch::query()->firstOrFail();
        $branch->update(['show_on_website' => true, 'name' => 'Main Street', 'address' => '1 Main Street', 'phone' => '9000000001']);

        $this->get('/branches/'.$branch->fresh()->slug)->assertOk()->assertSee('<title>Physiotherapy Clinic in Main Street', false);
    }
}
