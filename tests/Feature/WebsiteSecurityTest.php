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
use App\Support\SiteImages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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

    // ═══ E3 / E11 ═══

    public function test_site_images_reject_huge_dimensions_and_unreadable_files_but_accept_normal_ones(): void
    {
        Storage::fake('public');

        $path = SiteImages::store(UploadedFile::fake()->image('ok.jpg', 800, 600), 1400);
        Storage::disk('public')->assertExists($path);

        try {
            SiteImages::store(UploadedFile::fake()->image('wide.jpg', 7000, 10), 1400, 'photo');
            $this->fail('oversized picture accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('photo', $e->errors());
        }
        $this->expectException(ValidationException::class);
        SiteImages::store(UploadedFile::fake()->createWithContent('bad.jpg', 'not an image at all'), 1400);
    }

    public function test_a_corrupt_file_is_never_stored_raw(): void
    {
        Storage::fake('public');
        $before = Storage::disk('public')->allFiles();
        try {
            SiteImages::store(UploadedFile::fake()->createWithContent('bad.png', 'garbage'), 1400);
        } catch (ValidationException) {
        }
        $this->assertSame($before, Storage::disk('public')->allFiles());
    }

    public function test_the_old_picture_survives_a_failed_replacement(): void
    {
        Storage::fake('public');
        $admin = $this->staff($this->a, $this->branchA);
        $old = SiteImages::store(UploadedFile::fake()->image('old.jpg', 800, 600), 1400);
        $t = $this->make(new WebsiteTreatment(['slug' => 'imp', 'title' => 'Imp', 'summary' => 's', 'icon' => 'bi-stars', 'is_active' => true, 'image_path' => $old]), $this->a);

        $this->actingAs($admin)->from('/website/treatments')->put("/website/treatments/{$t->id}", [
            'title' => 'Imp', 'slug' => 'imp', 'summary' => 's', 'icon' => 'bi-stars', 'image' => UploadedFile::fake()->image('huge.jpg', 7000, 10),
        ])->assertSessionHasErrors('image');

        Storage::disk('public')->assertExists($old);
        $this->assertSame($old, $t->fresh()->image_path);

        $this->put("/website/treatments/{$t->id}", ['title' => 'Imp', 'slug' => 'imp', 'summary' => 's', 'icon' => 'bi-stars', 'image' => UploadedFile::fake()->image('new.jpg', 900, 600)])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($old);
        $this->assertNotSame($old, $t->fresh()->image_path);
    }

    // ═══ E4 ═══

    public function test_a_signed_in_staff_member_sees_the_address_clinics_brand_not_their_own(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('logos/a.png', 'AAA-LOGO');
        Storage::disk('public')->put('logos/b.png', 'BBB-LOGO');
        Setting::setMany(['hospital_name' => 'Alpha Dental', 'site_name' => 'Alpha Dental', 'hospital_logo' => 'logos/a.png', 'brand_accent' => '#112233'], $this->a->id);
        Setting::setMany(['hospital_name' => 'Beta Dental', 'site_name' => 'Beta Dental', 'hospital_logo' => 'logos/b.png', 'brand_accent' => '#AA3355'], $this->b->id);
        $staffA = $this->staff($this->a, $this->branchA);

        $html = $this->actingAs($staffA)->get('/beta')->assertOk()->getContent();
        $this->assertStringContainsString('Beta Dental', $html);
        $this->assertStringNotContainsString('Alpha Dental', $html);
        $this->assertStringContainsString('brand/logo?v='.substr(md5('logos/b.png'), 0, 8), $html);
        $this->assertStringNotContainsString(substr(md5('logos/a.png'), 0, 8), $html);
        $this->assertTrue(stripos($html, '#AA3355') !== false || stripos($html, 'aa3355') !== false);
        $this->assertStringNotContainsStringIgnoringCase('#112233', $html);

        $this->actingAs($staffA)->get('/beta/brand/logo')->assertOk();
        $this->assertSame('BBB-LOGO', file_get_contents($this->actingAs($staffA)->get('/beta/brand/logo')->baseResponse->getFile()->getPathname()));
    }

    // ═══ E5 ═══

    public function test_social_and_review_links_must_be_http_or_https(): void
    {
        $admin = $this->staff($this->a, $this->branchA);
        foreach (['site_review_url', 'site_instagram', 'site_facebook', 'site_youtube'] as $key) {
            $this->actingAs($admin)->put('/website', [$key => 'javascript:alert(1)'])->assertSessionHasErrors($key);
            $this->put('/website', [$key => 'ftp://example.com/x'])->assertSessionHasErrors($key);
            $this->put('/website', [$key => 'https://example.com/x'])->assertSessionHasNoErrors();
        }
    }

    // ═══ E7 / E8 ═══

    public function test_the_sitemap_lists_team_only_when_there_is_a_public_doctor(): void
    {
        $this->assertStringNotContainsString('/beta/team', $this->get('/beta/sitemap.xml')->assertOk()->getContent());
        $this->assertStringContainsString('/beta/about', $this->get('/beta/sitemap.xml')->getContent());

        $this->make(new Doctor(['name' => 'Dr Visible', 'specialization' => 'Ortho', 'is_active' => true, 'show_on_website' => true]), $this->b);
        Cache::flush();
        $xml = $this->get('/beta/sitemap.xml')->getContent();
        $this->assertStringContainsString('<loc>'.url('/beta/team').'</loc>', $xml);
    }

    public function test_track_ignores_events_whose_path_is_not_a_site_path(): void
    {
        $count = fn () => \App\Models\WebsiteEvent::query()->withoutGlobalScopes()->count();

        $this->post('/beta/track', ['type' => 'call', 'path' => '/treatments'])->assertNoContent();
        $this->assertSame(1, $count());

        $this->post('/beta/track', ['type' => 'call', 'path' => 'javascript:alert(1)'])->assertNoContent();
        $this->post('/beta/track', ['type' => 'call', 'path' => '/'.str_repeat('a', 300)])->assertNoContent();
        $this->assertSame(1, $count());

        $this->post('/beta/track', ['type' => 'call', 'path' => '/x', 'label' => str_repeat('l', 121)])->assertSessionHasErrors('label');
    }

    // ═══ A1 / A4 ═══

    public function test_a_stray_branch_user_row_to_another_clinic_grants_no_access(): void
    {
        $nurse = $this->staff($this->a, $this->branchA, 'receptionist');
        \DB::table('branch_user')->insert(['user_id' => $nurse->id, 'branch_id' => $this->branchB->id]);

        $ids = $nurse->fresh()->accessibleBranches()->pluck('id')->all();
        $this->assertSame([$this->branchA->id], $ids);

        $this->actingAs($nurse)->post('/branch/switch', ['branch' => $this->branchB->id])->assertForbidden();
        // even with the other clinic's branch id forced into the session, the request resolves to the user's own clinic
        $request = \Illuminate\Http\Request::create('/dashboard');
        $request->setUserResolver(fn () => $nurse->fresh());
        $request->setLaravelSession(app('session.store'));
        $request->session()->put(\App\Http\Middleware\ResolveBranch::SESSION_KEY, $this->branchB->id);
        app(\App\Http\Middleware\ResolveBranch::class)->handle($request, fn () => response('ok'));
        $current = app(\App\Support\CurrentBranch::class);
        $this->assertSame($this->a->id, $current->filterOrganizationId());
        $this->assertSame($this->branchA->id, $current->model()->id);
        $current->clear();

        $admin = $this->staff($this->a, $this->branchA);
        $this->assertSame([$this->branchA->id], $admin->accessibleBranches()->pluck('id')->all());
    }

    public function test_the_branch_limit_still_holds_for_sequential_saves(): void
    {
        $admin = $this->staff($this->a, $this->branchA);   // plan: 2 active branches, 1 in use

        $this->actingAs($admin)->post('/branches', ['name' => 'Second', 'code' => 'S2', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post('/branches', ['name' => 'Third', 'code' => 'S3', 'is_active' => 1])->assertSessionHasErrors('name');
        $this->assertSame(2, $this->a->fresh()->activeBranchCount());

        $this->post('/branches', ['name' => 'Third inactive', 'code' => 'S4'])->assertSessionHasNoErrors();   // inactive branches are not limited
        $this->assertSame(3, Branch::query()->withoutGlobalScopes()->where('organization_id', $this->a->id)->count());
    }

    // ═══ A5 ═══

    public function test_a_patient_signed_in_at_one_clinic_is_signed_out_on_another_clinics_portal(): void
    {
        $patient = (new \App\Models\Patient)->forceFill(['uhid' => 'PAT-2026-900001', 'name' => 'Asha Verma', 'gender' => 'female', 'date_of_birth' => '1990-01-01', 'phone' => '9876543210']);
        $patient->organization_id = $this->a->id;
        $patient->branch_id = $this->branchA->id;
        $patient->save();
        $account = new \App\Models\PatientAccount(['patient_id' => $patient->id, 'password' => bcrypt('secret-pass'), 'is_active' => true, 'must_change_password' => false]);
        $account->organization_id = $this->a->id;
        $account->save();

        $this->actingAs($account, 'patient')->get('/alpha/patient')->assertOk();

        $this->get('/beta/patient')->assertRedirect(url('/beta/patient/login'));
        $this->assertGuest('patient');

        $this->get('/alpha/patient')->assertRedirect(url('/alpha/patient/login'));   // signed out everywhere until they sign in again
    }
}
