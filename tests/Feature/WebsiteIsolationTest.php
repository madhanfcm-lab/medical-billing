<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Enquiry;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Setting;
use App\Models\User;
use App\Models\WebsiteArticle;
use App\Models\WebsiteCase;
use App\Models\WebsiteEvent;
use App\Models\WebsitePhoto;
use App\Models\WebsiteTreatment;
use App\Services\WebsiteContent;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Stage 1 of the central-database plan: two clinics share one database and must never see, change or learn of each other's
 * website data; an address that names no clinic is a 404 (never "the first clinic"); and a public page never carries a doctor's
 * fee or private phone, a patient, or a finance value.
 */
class WebsiteIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;

    private Organization $b;

    private Branch $branchA;

    private Branch $branchB;

    private User $adminA;

    private User $adminB;

    private array $treatment = [];

    private array $article = [];

    private array $photo = [];

    private array $case = [];

    /** Values that must never reach a visitor. */
    private const SECRETS = ['7731', '9810099999', 'ZZSentinelPatient', '9000011111', 'ZZ-SECRET-RAZORPAY', 'ZZ-BANK-ACCOUNT-123', 'doctor-private@example.test'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['clinic.root_page' => 'coming_soon', 'app.name' => 'Clinic Platform']);
        $this->a = $this->clinic('Alpha Dental', 'alpha', 'Alpha Town', '9810011111');
        $this->b = $this->clinic('Beta Dental', 'beta', 'Beta City', '9820022222');
        $this->branchA = Branch::query()->withoutGlobalScopes()->where('organization_id', $this->a->id)->firstOrFail();
        $this->branchB = Branch::query()->withoutGlobalScopes()->where('organization_id', $this->b->id)->firstOrFail();

        // Private data that sits in the same database as the public website.
        Patient::factory()->create(['name' => 'ZZSentinelPatient One', 'phone' => '9000011111']);
        Setting::setMany(['razorpay_key_secret' => 'ZZ-SECRET-RAZORPAY', 'bank_account' => 'ZZ-BANK-ACCOUNT-123'], $this->a->id);
        Setting::setMany(['razorpay_key_secret' => 'ZZ-SECRET-RAZORPAY', 'bank_account' => 'ZZ-BANK-ACCOUNT-123'], $this->b->id);

        foreach (['a' => $this->a, 'b' => $this->b] as $k => $org) {
            $n = strtoupper($k) === 'A' ? 'Alpha' : 'Beta';
            $doc = new Doctor(['name' => "Dr {$n} Sentinel", 'specialization' => "{$n} Orthodontist", 'phone' => '9810099999', 'consultation_fee' => 7731,
                'is_active' => true, 'show_on_website' => true, 'bio' => "{$n} doctor bio", 'qualifications' => 'BDS']);
            $doc->organization_id = $org->id;
            $doc->save();
            $t = $this->make(new WebsiteTreatment(['slug' => 'implants', 'title' => "{$n} Implants", 'summary' => "{$n} implant summary", 'body' => "{$n} implant body", 'is_active' => true]), $org);
            $t2 = $this->make(new WebsiteTreatment(['slug' => strtolower($n).'-only-whitening', 'title' => "{$n} Only Whitening", 'summary' => 's', 'body' => 'b', 'is_active' => true]), $org);
            $this->treatment[$k] = [$t, $t2];
            $this->article[$k] = $this->make(new WebsiteArticle(['slug' => strtolower($n).'-news', 'title' => "{$n} News Story", 'excerpt' => 'e', 'body' => 'body', 'is_published' => true, 'published_at' => now()]), $org);
            $this->photo[$k] = $this->make(new WebsitePhoto(['path' => "website/{$k}.jpg", 'caption' => "{$n} Photo Caption", 'is_active' => true]), $org);
            $this->case[$k] = $this->make(new WebsiteCase(['title' => "{$n} Smile Case", 'treatment' => 'x', 'before_path' => "website/{$k}-before.jpg", 'after_path' => "website/{$k}-after.jpg", 'consent_given' => true, 'is_active' => true]), $org);
        }

        $this->adminA = $this->staff($this->a, $this->branchA);
        $this->adminB = $this->staff($this->b, $this->branchB);
    }

    private function clinic(string $name, string $slug, string $town, string $phone): Organization
    {
        $org = Organization::create(['name' => $name, 'max_branches' => 2, 'is_active' => true]);
        $org->forceFill(['subdomain' => $slug, 'primary_specialty' => 'dental', 'specialty_state' => 'confirmed'])->save();
        $branch = new Branch(['name' => "{$name} Main Branch", 'code' => 'MAIN', 'is_active' => true, 'show_on_website' => true, 'slug' => "{$slug}-main", 'address' => "1 {$town} Road", 'phone' => $phone]);
        $branch->organization_id = $org->id;
        $branch->save();
        Setting::setMany(['hospital_name' => $name, 'site_name' => $name, 'site_location' => $town, 'site_tagline' => "{$name} tagline", 'site_phone' => '+91 '.$phone], $org->id);

        return $org;
    }

    private function make(Model $model, Organization $org): Model
    {
        $model->organization_id = $org->id;
        $model->save();

        return $model;
    }

    private function staff(Organization $org, Branch $branch): User
    {
        $u = User::factory()->create(['organization_id' => $org->id])->assignRole('admin');
        $u->branches()->sync([$branch->id]);

        return $u;
    }

    /** Every public page of a clinic, with the path to ask for. */
    private function publicPaths(string $prefix, string $own): array
    {
        $n = $own === 'a' ? 'alpha' : 'beta';
        $slug = $n === 'alpha' ? 'dr-alpha-sentinel' : 'dr-beta-sentinel';

        return ["{$prefix}", "{$prefix}/about", "{$prefix}/treatments", "{$prefix}/treatments/implants", "{$prefix}/treatments/{$n}-only-whitening", "{$prefix}/team", "{$prefix}/team/{$slug}",
            "{$prefix}/branches/{$n}-main", "{$prefix}/gallery", "{$prefix}/blog", "{$prefix}/blog/{$n}-news", "{$prefix}/contact", "{$prefix}/book", "{$prefix}/privacy",
            "{$prefix}/technology", "{$prefix}/patient-resources", "{$prefix}/sitemap.xml", "{$prefix}/robots.txt"];
    }

    // ═══ an address that names no clinic ═══

    public function test_an_unknown_clinic_name_is_a_404_everywhere(): void
    {
        foreach (['/nosuch', '/nosuch/about', '/nosuch/treatments', '/nosuch/book', '/nosuch/sitemap.xml'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->post('/nosuch/enquiry', ['name' => 'Asha Verma', 'phone' => '9876543210', 'consent' => '1'])->assertNotFound();
        $this->assertSame(0, Enquiry::query()->withoutGlobalScopes()->count());
    }

    public function test_the_bare_address_is_coming_soon_and_never_shows_the_first_clinic(): void
    {
        $first = Organization::query()->orderBy('id')->firstOrFail();
        $this->get('/')->assertOk()->assertSee('Coming soon')->assertDontSee('Alpha Dental')->assertDontSee('Beta Dental');

        foreach (['/about', '/treatments', '/treatments/implants', '/team', '/book', '/contact', '/gallery', '/blog', '/privacy', '/technology', '/patient-resources', '/sitemap.xml', '/branches/alpha-main'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->post('/enquiry', ['name' => 'Asha Verma', 'phone' => '9876543210', 'consent' => '1'])->assertNotFound();
        $this->assertSame(0, Enquiry::query()->withoutGlobalScopes()->count());

        $robots = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertStringNotContainsString('Sitemap:', $robots);
        $this->assertNotNull($first);
    }

    public function test_the_beacon_and_visit_counters_ignore_an_address_that_names_no_clinic(): void
    {
        $this->post('/track', ['type' => 'call'])->assertNoContent();
        $this->get('/');
        $this->assertSame(0, WebsiteEvent::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, DB::table('website_visits')->count());
    }

    public function test_the_public_content_service_refuses_to_pick_a_clinic_for_itself(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        new WebsiteContent;
    }

    public function test_an_unknown_subdomain_is_a_404_and_a_known_one_shows_only_its_own_clinic(): void
    {
        config(['clinic.base_domain' => 'example.test']);

        $this->get('http://nope.example.test/')->assertNotFound();
        $this->get('http://nope.example.test/treatments')->assertNotFound();
        $this->get('http://alpha.example.test/')->assertOk()->assertSee('Alpha Town')->assertDontSee('Beta City');
        $this->get('http://beta.example.test/treatments/implants')->assertOk()->assertSee('Beta Implants')->assertDontSee('Alpha Implants');
        $this->get('http://alpha.example.test/treatments/beta-only-whitening')->assertNotFound();
    }

    // ═══ two clinics, one database ═══

    public function test_each_clinics_public_pages_show_only_its_own_data(): void
    {
        foreach ([['/alpha', 'a', 'Beta'], ['/beta', 'b', 'Alpha']] as [$prefix, $own, $foreign]) {
            foreach ($this->publicPaths($prefix, $own) as $path) {
                $response = $this->get($path);
                $response->assertOk();   // $path
                $html = $response->getContent();
                $this->assertStringNotContainsString($foreign, $html, "{$path} shows {$foreign} data");
                $this->assertStringNotContainsString(strtolower($foreign).'-main', $html, "{$path} links to the other clinic's branch");
            }
        }
        $this->get('/alpha/treatments/implants')->assertSee('Alpha Implants')->assertSee('Alpha implant body');
        $this->get('/beta/treatments/implants')->assertSee('Beta Implants')->assertSee('Beta implant body');   // the same slug in both clinics
    }

    public function test_a_page_of_the_other_clinic_cannot_be_reached_through_this_clinics_address(): void
    {
        $this->get('/alpha/treatments/beta-only-whitening')->assertNotFound();
        $this->get('/alpha/team/dr-beta-sentinel')->assertNotFound();
        $this->get('/alpha/branches/beta-main')->assertNotFound();
        $this->get('/alpha/blog/beta-news')->assertNotFound();
        $this->get('/beta/treatments/alpha-only-whitening')->assertNotFound();
        $this->get('/beta/team/dr-alpha-sentinel')->assertNotFound();
        $this->get('/beta/branches/alpha-main')->assertNotFound();
        $this->get('/beta/blog/alpha-news')->assertNotFound();
    }

    public function test_the_sitemap_lists_only_this_clinics_pages(): void
    {
        $a = $this->get('/alpha/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('alpha-only-whitening', $a);
        $this->assertStringContainsString('alpha-news', $a);
        $this->assertStringNotContainsString('beta', $a);
    }

    public function test_an_enquiry_is_saved_for_the_clinic_whose_address_it_came_in_on_even_with_another_clinics_branch_id(): void
    {
        $this->post('/alpha/enquiry', ['name' => 'Asha Verma', 'phone' => '9876543210', 'consent' => '1', 'branch_id' => $this->branchB->id])->assertRedirect();

        $e = Enquiry::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame($this->a->id, $e->organization_id);
        $this->assertSame($this->branchA->id, $e->branch_id);   // the other clinic's branch id is ignored
        $this->assertSame(0, Enquiry::query()->withoutGlobalScopes()->where('organization_id', $this->b->id)->count());
    }

    public function test_visits_and_taps_are_counted_for_the_clinic_visited(): void
    {
        $chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';
        $this->withHeaders(['User-Agent' => $chrome])->withServerVariables(['REMOTE_ADDR' => '49.37.12.200'])->get('/beta/treatments')->assertOk();
        $this->withHeaders(['User-Agent' => $chrome])->withServerVariables(['REMOTE_ADDR' => '49.37.12.200'])->post('/beta/track', ['type' => 'call', 'label' => 'x'])->assertNoContent();

        $this->assertSame([$this->b->id], DB::table('website_visits')->pluck('organization_id')->unique()->values()->all());
        $this->assertSame([$this->b->id], DB::table('website_events')->pluck('organization_id')->unique()->values()->all());
    }

    // ═══ what a visitor can never be given ═══

    public function test_public_pages_never_carry_fees_private_phones_patients_or_finance_values(): void
    {
        foreach ([['/alpha', 'a'], ['/beta', 'b']] as [$prefix, $own]) {
            foreach ($this->publicPaths($prefix, $own) as $path) {
                $html = $this->get($path)->getContent();
                foreach (self::SECRETS as $secret) {
                    $this->assertStringNotContainsString($secret, $html, "{$path} exposes {$secret}");
                }
            }
        }
        $json = $this->postJson('/alpha/enquiry', ['name' => 'Asha Verma', 'phone' => '9876543210', 'consent' => '1'])->assertOk()->getContent();
        foreach (self::SECRETS as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
    }

    public function test_a_doctor_loaded_for_the_public_site_has_no_fee_or_phone_to_leak(): void
    {
        $doctor = (new WebsiteContent($this->a->id))->doctors()->first();

        $this->assertNotNull($doctor);
        $this->assertSame('Dr Alpha Sentinel', $doctor->name);
        foreach (['consultation_fee', 'phone', 'user_id', 'created_by'] as $column) {
            $this->assertArrayNotHasKey($column, $doctor->getAttributes(), "{$column} must not be loaded for the public site");
        }
    }

    // ═══ the Studio (staff website screens) ═══

    public function test_staff_see_and_reach_only_their_own_clinics_website_records(): void
    {
        $this->actingAs($this->adminB)->get('/website/treatments')->assertOk()->assertSee('Beta Only Whitening')->assertDontSee('Alpha Only Whitening');
        $this->actingAs($this->adminB)->get('/website/gallery')->assertOk()->assertSee('Beta Photo Caption')->assertDontSee('Alpha Photo Caption');
        $this->actingAs($this->adminB)->get('/website/articles')->assertOk()->assertSee('Beta News Story')->assertDontSee('Alpha News Story');
        $this->actingAs($this->adminB)->get('/website/cases')->assertOk()->assertSee('Beta Smile Case')->assertDontSee('Alpha Smile Case');

        $this->actingAs($this->adminB)->get('/website/seo')->assertOk()->assertSee('Beta')->assertDontSee('Alpha Dental');
        $this->actingAs($this->adminB)->get('/website/treatments/create')->assertOk()->assertDontSee('Alpha');

        [$t] = $this->treatment['a'];
        $this->actingAs($this->adminB)->get("/website/treatments/{$t->id}/edit")->assertNotFound();
        $this->actingAs($this->adminB)->put("/website/treatments/{$t->id}", ['slug' => 'hijack', 'title' => 'Hijacked', 'summary' => 's', 'body' => 'b', 'is_active' => 1])->assertNotFound();
        $this->actingAs($this->adminB)->delete("/website/treatments/{$t->id}")->assertNotFound();
        $this->assertSame('Alpha Implants', WebsiteTreatment::query()->withoutGlobalScopes()->find($t->id)->title);

        $p = $this->photo['a'];
        $this->actingAs($this->adminB)->put("/website/gallery/{$p->id}", ['caption' => 'Hijacked'])->assertNotFound();
        $this->actingAs($this->adminB)->delete("/website/gallery/{$p->id}")->assertNotFound();
        $this->assertNotNull(WebsitePhoto::query()->withoutGlobalScopes()->find($p->id));

        $art = $this->article['a'];
        $this->actingAs($this->adminB)->get("/website/articles/{$art->id}/edit")->assertNotFound();
        $this->actingAs($this->adminB)->delete("/website/articles/{$art->id}")->assertNotFound();
        $this->assertNotNull(WebsiteArticle::query()->withoutGlobalScopes()->find($art->id));

        $c = $this->case['a'];
        $this->actingAs($this->adminB)->get("/website/cases/{$c->id}/edit")->assertNotFound();
        $this->actingAs($this->adminB)->delete("/website/cases/{$c->id}")->assertNotFound();
        $this->assertNotNull(WebsiteCase::query()->withoutGlobalScopes()->find($c->id));
    }

    public function test_saving_website_settings_changes_only_the_signed_in_clinic(): void
    {
        $this->actingAs($this->adminB)->put('/website', ['site_tagline' => 'Beta new tagline'])->assertRedirect();

        $this->assertSame('Beta new tagline', Setting::get('site_tagline', null, $this->b->id));
        $this->assertSame('Alpha Dental tagline', Setting::get('site_tagline', null, $this->a->id));
        $this->get('/alpha')->assertSee('Alpha Dental tagline')->assertDontSee('Beta new tagline');
    }
}
