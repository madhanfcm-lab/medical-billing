<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Models\WebsiteArticle;
use App\Models\WebsiteTreatment;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Stage 1 fixes: brand fallback, JSON-LD escaping, tenant-first branding, link validation, sitemap and tracking input. */
class WebsiteSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Organization $a;

    private Organization $b;

    private Branch $branchA;

    private Branch $branchB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['clinic.root_page' => 'coming_soon', 'app.name' => 'Clinic Platform']);
        [$this->a, $this->branchA] = $this->clinic('Alpha Dental', 'alpha');
        [$this->b, $this->branchB] = $this->clinic('Beta Dental', 'beta');
    }

    private function clinic(string $name, string $slug): array
    {
        $org = Organization::create(['name' => $name, 'max_branches' => 2, 'is_active' => true]);
        $org->forceFill(['subdomain' => $slug, 'primary_specialty' => 'dental', 'specialty_state' => 'confirmed'])->save();
        $branch = new Branch(['name' => "{$name} Main", 'code' => 'MAIN', 'is_active' => true, 'show_on_website' => true, 'slug' => "{$slug}-main"]);
        $branch->organization_id = $org->id;
        $branch->save();

        return [$org, $branch];
    }

    private function make(Model $model, Organization $org): Model
    {
        $model->organization_id = $org->id;
        $model->save();

        return $model;
    }

    private function staff(Organization $org, Branch $branch, string $role = 'admin'): User
    {
        $u = User::factory()->create(['organization_id' => $org->id])->assignRole($role);
        $u->branches()->sync([$branch->id]);

        return $u;
    }

    // ═══ E1 / A3 ═══

    public function test_a_clinic_with_no_stored_name_shows_its_own_organization_name_never_harya(): void
    {
        Setting::setMany(['hospital_name' => 'Harya Dental Care'], $this->a->id);
        Cache::flush();

        $this->assertSame('Harya Dental Care', Setting::get('hospital_name', null, $this->a->id));
        $this->assertSame('Beta Dental', Setting::get('hospital_name', null, $this->b->id));
        $html = $this->get('/beta')->assertOk()->getContent();
        $this->assertStringContainsString('Beta Dental', $html);
        $this->assertStringNotContainsString('Harya', $html);
        $this->get('/beta/about')->assertOk()->assertDontSee('Harya');
    }

    // ═══ E2 ═══

    public function test_a_script_closing_tag_in_site_text_never_appears_raw(): void
    {
        $evil = '</script><script>alert(1)</script>';
        $this->b->forceFill(['name' => 'Beta '.$evil])->save();
        Setting::setMany(['hospital_name' => 'Beta '.$evil, 'site_name' => 'Beta '.$evil], $this->b->id);
        $doc = $this->make(new Doctor(['name' => 'Dr Evil', 'specialization' => 'Ortho', 'is_active' => true, 'show_on_website' => true, 'bio' => $evil]), $this->b);
        $this->make(new WebsiteTreatment(['slug' => 'evil-t', 'title' => 'Evil', 'summary' => $evil, 'body' => 'b', 'is_active' => true]), $this->b);
        $this->make(new WebsiteArticle(['slug' => 'evil-a', 'title' => $evil, 'excerpt' => $evil, 'body' => 'b', 'is_published' => true, 'published_at' => now()]), $this->b);
        Cache::flush();

        foreach (['/beta', '/beta/team/'.$doc->slug, '/beta/treatments/evil-t', '/beta/blog/evil-a', '/beta/treatments', '/beta/contact'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString($evil, $html, $url);
            $this->assertStringNotContainsString('<script>alert(1)', $html, $url);
        }
    }
}
