<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Models\WebsiteArticle;
use App\Models\WebsiteCase;
use App\Models\WebsiteEvent;
use App\Models\WebsitePhoto;
use App\Models\WebsiteVisit;
use App\Services\GooglePlaces;
use App\Services\WebsiteAnalytics;
use App\Support\ArticleFormatter;
use App\Support\OpeningHours;
use App\Support\SiteImages;
use App\Support\UserAgent;
use Carbon\Carbon;
use Database\Seeders\HaryaTeamSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsesClinicAddress;
use Tests\TestCase;

/** Search-engine readiness of the public website, and the visitor log that staff read. */
class SeoAndVisitorsTest extends TestCase
{
    use UsesClinicAddress;
    use RefreshDatabase;

    private Branch $main;

    private User $admin;

    private const CHROME = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();
        Organization::query()->update(['primary_specialty' => 'dental', 'specialty_state' => 'confirmed']);   // these tests describe a dental clinic's starter site
        $this->seed(RolesAndPermissionsSeeder::class);
        Branch::query()->delete();
        $this->main = Branch::create(['name' => 'Kundrathur Main Branch', 'code' => 'KUN', 'address' => '51A Main Road, Kundrathur', 'phone' => '+91 90000 00001', 'is_active' => true,
            'latitude' => 12.9967, 'longitude' => 80.0894, 'areas' => 'Porur, Pammal', 'about' => 'Our first clinic.', 'hours' => [['days' => 'Monday – Saturday', 'time' => '9:30 AM – 9:00 PM']]]);
        $this->admin = User::factory()->create()->assignRole('admin');
    }

    // ═══ SEO ═══

    public function test_each_branch_has_its_own_page_with_a_title_and_map_position(): void
    {
        $this->assertSame('kundrathur-main-branch', $this->main->slug);
        $this->get('/branches/kundrathur-main-branch')->assertOk()->assertSee('<title>Dental Clinic in Kundrathur Main Branch', false)->assertSee('Our first clinic.')->assertSee('Porur, Pammal')
            ->assertSee('"latitude":12.9967', false)->assertSee('BreadcrumbList', false)->assertSee('rel="canonical" href="'.$this->clinicUrl('/branches/kundrathur-main-branch').'"', false);
        $this->get('/branches/nowhere')->assertNotFound();
    }

    public function test_titles_can_be_overridden_and_the_home_page_has_a_keyword_heading(): void
    {
        Setting::setMany(['site_location' => 'Kundrathur, Chennai', 'site_seo_title' => 'Best Dentist in Kundrathur | Harya', 'site_seo_description' => 'Gentle dental care.', 'site_google_verification' => 'abc123']);
        $this->get('/')->assertSee('<title>Best Dentist in Kundrathur | Harya</title>', false)->assertSee('content="Gentle dental care."', false)->assertSee('google-site-verification" content="abc123"', false)
            ->assertSee('<h1>Dental clinic in Kundrathur, Chennai</h1>', false);
    }

    public function test_the_sitemap_lists_locations_and_articles_and_robots_points_to_it(): void
    {
        WebsiteArticle::create(['slug' => 'toothache-tips', 'title' => 'Toothache tips', 'excerpt' => 'What to do.', 'body' => "First.\n\nSecond.", 'published_at' => now()->subDay(), 'is_published' => true]);
        WebsiteArticle::create(['slug' => 'draft-one', 'title' => 'Draft', 'excerpt' => 'x', 'body' => 'x', 'published_at' => now(), 'is_published' => false]);

        $this->get('/sitemap.xml')->assertOk()->assertSee('/branches/kundrathur-main-branch', false)->assertSee('/blog/toothache-tips', false)->assertSee('<lastmod>', false)->assertDontSee('draft-one');
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.$this->clinicUrl('/sitemap.xml'), false)->assertSee('Disallow: /dashboard');
    }

    public function test_the_staff_system_is_kept_out_of_search_engines_but_the_website_is_not(): void
    {
        $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->actingAs($this->admin)->get('/website')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/')->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_articles_show_only_when_live_and_carry_article_data(): void
    {
        $this->get('/blog')->assertOk()->assertSee('being written');   // nothing is shown until the clinic writes an article
        WebsiteArticle::create(['slug' => 'braces-guide', 'title' => 'A guide to braces', 'excerpt' => 'Plain answers.', 'body' => "## Types\n\n- Metal\n- Clear", 'published_at' => now()->subDay(), 'is_published' => true, 'author' => 'Dr. Harini']);
        WebsiteArticle::create(['slug' => 'later', 'title' => 'Scheduled', 'excerpt' => 'x', 'body' => 'x', 'published_at' => now()->addWeek(), 'is_published' => true]);

        $this->get('/blog')->assertOk()->assertSee('A guide to braces')->assertDontSee('Scheduled');
        $this->get('/blog/braces-guide')->assertOk()->assertSee('"@type":"Article"', false)->assertSee('<li>Metal</li>', false)->assertSee('Dr. Harini');
        $this->get('/blog/later')->assertNotFound();
    }

    public function test_the_page_has_no_dark_black_theme_or_fake_rating_data(): void
    {
        $css = file_get_contents(public_path('css/site.css'));
        $this->assertStringContainsString('DM Serif Display', $css);
        $this->get('/')->assertDontSee('AggregateRating', false)->assertDontSee('Playfair');
    }

    // ═══ Google reviews ═══

    public function test_the_rating_and_reviews_come_from_google_and_are_cached(): void
    {
        config(['services.google.places_key' => 'KEY']);
        Setting::setMany(['site_google_place_id' => 'ChIJabc']);
        Http::fake(['places.googleapis.com/*' => Http::response(['rating' => 4.7, 'userRatingCount' => 210, 'googleMapsUri' => 'https://maps.google.com/?cid=1', 'displayName' => ['text' => 'Harya'],
            'reviews' => [['rating' => 5, 'text' => ['text' => 'Very gentle doctor.'], 'authorAttribution' => ['displayName' => 'Anu'], 'relativePublishTimeDescription' => 'a month ago']]])]);

        $this->actingAs($this->admin)->post('/website/google-sync')->assertRedirect()->assertSessionHas('success');
        $this->assertSame(4.7, GooglePlaces::cached()['rating']);
        $this->get('/')->assertSee('4.7')->assertSee('210')->assertSee('Very gentle doctor.')->assertSee('Anu')->assertSee('https://maps.google.com/?cid=1', false);
        Http::assertSent(fn ($r) => $r->hasHeader('X-Goog-Api-Key', 'KEY') && str_contains($r->url(), 'ChIJabc'));
    }

    public function test_a_google_failure_is_reported_and_nothing_is_invented(): void
    {
        config(['services.google.places_key' => 'KEY']);
        Setting::setMany(['site_google_place_id' => 'ChIJabc']);
        Http::fake(['places.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid']], 400)]);

        $this->actingAs($this->admin)->post('/website/google-sync')->assertRedirect()->assertSessionHas('error');
        $this->get('/')->assertOk()->assertDontSee('Google reviews');
    }

    // ═══ visitors ═══

    public function test_a_page_visit_is_logged_with_time_device_and_source_but_no_full_ip(): void
    {
        $this->withHeaders(['User-Agent' => self::CHROME, 'Referer' => 'https://www.google.com/'])->withServerVariables(['REMOTE_ADDR' => '49.37.12.200'])->get('/treatments?utm_campaign=diwali')->assertOk();

        $v = WebsiteVisit::query()->firstOrFail();
        $this->assertSame('/treatments', $v->path);
        $this->assertSame('mobile', $v->device);
        $this->assertSame('google', $v->source);
        $this->assertSame('diwali', $v->utm_campaign);
        $this->assertSame('49.37.12.0', $v->ip_masked);
        $this->assertNotNull($v->visited_at);
        $this->assertFalse($v->is_bot);
    }

    public function test_crawlers_are_kept_apart_and_staff_and_errors_are_not_counted(): void
    {
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])->get('/')->assertOk();
        $this->assertTrue(WebsiteVisit::query()->firstOrFail()->is_bot);

        WebsiteVisit::query()->delete();
        $this->get('/branches/nowhere')->assertNotFound();
        $this->actingAs($this->admin)->withHeaders(['User-Agent' => self::CHROME])->get('/')->assertOk();
        $v = WebsiteVisit::firstOrFail();   // the owner checking their own site is recorded, but as staff
        $this->assertTrue($v->is_staff);
        $this->assertSame(0, WebsiteAnalytics::forRange($v->organization_id, 'today')->summary()['views']);   // and left out of the numbers
        $this->assertSame(1, WebsiteAnalytics::forRange($v->organization_id, 'today')->visits(false, true)->count());
    }

    public function test_taps_on_call_and_whatsapp_are_counted_and_junk_is_refused(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->post('/track', ['type' => 'call', 'path' => '/contact'])->assertNoContent();
        $this->post('/track', ['type' => 'whatsapp'])->assertNoContent();
        $this->postJson('/track', ['type' => 'hack'])->assertStatus(422);
        $this->assertSame(['call', 'whatsapp'], WebsiteEvent::query()->orderBy('id')->pluck('type')->all());
    }

    public function test_the_admin_reads_the_visitor_log_with_times(): void
    {
        $this->withHeaders(['User-Agent' => self::CHROME])->get('/about');
        $this->withHeaders(['User-Agent' => self::CHROME])->get('/contact');
        WebsiteVisit::query()->where('path', '/about')->update(['visited_at' => now()->subDay()]);

        $this->actingAs($this->admin)->get('/website/visitors')->assertOk()->assertSee('Visit log')->assertSee('Page views')->assertSee('Visits per day');
        $rows = $this->actingAs($this->admin)->getJson('/website/visitors?range=7&draw=1&start=0&length=10&order[0][column]=0&order[0][dir]=desc&columns[0][data]=visited_at&columns[0][orderable]=true', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');
        $this->assertCount(2, $rows);
        $this->assertStringContainsString('/contact', $rows[0]['path']);   // newest first
        $this->assertMatchesRegularExpression('/\d{2}-\d{2}-\d{4}/', $rows[0]['visited_at']);

        $this->actingAs(User::factory()->create()->assignRole('receptionist'))->get('/website/visitors')->assertForbidden();
    }

    public function test_old_visits_are_pruned(): void
    {
        $this->get('/about');
        WebsiteVisit::query()->update(['visited_at' => now()->subDays(402)]);
        $this->artisan('website:prune-visits')->assertSuccessful();
        $this->assertSame(0, WebsiteVisit::count());
    }

    public function test_user_agents_are_understood(): void
    {
        $this->assertSame('mobile', UserAgent::parse(self::CHROME)['device']);
        $this->assertTrue(UserAgent::parse('Mozilla/5.0 (compatible; bingbot/2.0)')['is_bot']);
        $this->assertFalse(UserAgent::parse('Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120 Safari/537.36')['is_bot']);
    }

    // ═══ admin ═══

    public function test_the_admin_writes_articles_and_sees_the_seo_check(): void
    {
        $this->actingAs($this->admin)->post('/website/articles', ['title' => 'Why scale your teeth', 'excerpt' => 'Short.', 'body' => 'Body text.', 'is_published' => 1, 'published_at' => now()->format('Y-m-d')])
            ->assertRedirect('/website/articles');
        $this->assertDatabaseHas('website_articles', ['slug' => 'why-scale-your-teeth', 'is_published' => true]);
        $this->get('/blog/why-scale-your-teeth')->assertOk();

        $this->actingAs($this->admin)->get('/website/seo')->assertOk()->assertSee('SEO check')->assertSee('Search Console connected');
        $this->put('/website', ['site_ga4_id' => 'not-valid'])->assertSessionHasErrors('site_ga4_id');
    }

    public function test_the_seeder_adds_the_real_branches_and_dentists_without_duplicates(): void
    {
        $this->seed(HaryaTeamSeeder::class);
        $this->seed(HaryaTeamSeeder::class);   // twice: no duplicates

        $this->assertSame(['Dr. Harini', 'Dr. Surya'], Doctor::query()->orderBy('name')->pluck('name')->all());
        $this->assertSame('MDS, FAM, MCHT', Doctor::where('name', 'Dr. Surya')->value('qualifications'));
        $this->assertSame(1, Branch::where('code', 'MEH')->count());
        $this->get('/team')->assertOk()->assertSee('Oral &amp; Maxillofacial Surgeon', false)->assertSee('Orthodontist &amp; Invisalign Provider', false);
        $this->get('/')->assertOk()->assertSee('Healthy Smile, Happy Life')->assertSee('+91 70105 44791');
    }

    public function test_doctor_profiles_technology_and_resources_pages(): void
    {
        $this->seed(HaryaTeamSeeder::class);
        $this->get('/team/dr-surya')->assertOk()->assertSee('MDS, FAM, MCHT')->assertSee('"@type":"Person"', false)->assertSee('Our other dentists')->assertSee('Dr. Harini');
        $this->get('/team/nobody')->assertNotFound();

        $this->get('/technology')->assertOk()->assertDontSee('autoclave');   // nothing is claimed until the clinic writes it
        Setting::setMany(['site_technology' => 'We sterilise instruments in an autoclave.', 'site_payment_info' => 'Cash and UPI accepted.']);
        $this->main->update(['facilities' => ['Digital X-ray']]);
        $this->get('/technology')->assertSee('autoclave')->assertSee('Digital X-ray');
        $this->get('/patient-resources')->assertOk()->assertSee('Cash and UPI accepted.')->assertSee('not a confirmed booking');
        $this->get('/sitemap.xml')->assertSee('/team/dr-surya', false)->assertSee('/technology', false)->assertSee('/patient-resources', false);
    }

    public function test_an_appointment_request_needs_consent_and_gets_a_reference_but_is_not_called_confirmed(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $body = ['name' => 'Meena Devi', 'phone' => '9876501234', 'branch_id' => $this->main->id];
        $this->postJson('/enquiry', $body)->assertStatus(422)->assertJsonValidationErrors('consent');

        $r = $this->postJson('/enquiry', $body + ['consent' => '1'])->assertOk()->assertJsonPath('success', true);
        $this->assertMatchesRegularExpression('/^REQ-\d{5}$/', $r->json('reference'));
        $this->assertStringContainsString('not confirmed yet', $r->json('message'));
    }

    public function test_errors_use_the_brand_page(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('We could not find that page');
    }

    public function test_with_nothing_entered_pages_say_so_politely_and_no_stock_pictures_appear(): void
    {
        $this->get('/blog')->assertOk()->assertSee('being written');
        $this->get('/gallery')->assertNotFound();
        $this->get('/team')->assertOk()->assertSee('being prepared');
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('images/site/', $html);
        $this->assertStringNotContainsString('hero-bg', $html);
        $this->assertStringNotContainsString('images/brand/logo-wide', $html);   // no other brand's logo is ever shown
        $this->assertStringContainsString('logo-wordmark', $html);              // until a logo is uploaded under Settings, the clinic name is the wordmark
    }

    public function test_the_book_page_is_a_four_step_request_that_reaches_the_front_desk(): void
    {
        $this->get('/book')->assertOk()->assertSee('Which branch is easiest for you?')->assertSee('What do you need?')->assertSee('When would you like to come?')->assertSee('Where can we reach you?')->assertSee('not a confirmed booking');
        $this->get('/book?branch='.$this->main->id.'&treatment=Dental%20implants')->assertOk()->assertSee('value="Dental implants" checked', false);

        $this->withoutMiddleware(ThrottleRequests::class)->postJson('/enquiry', ['name' => 'Kala Devi', 'phone' => '9876501111', 'branch_id' => $this->main->id, 'treatment' => 'Dental implants', 'time_slot' => 'Morning (10:00 AM - 01:00 PM)', 'consent' => '1'])
            ->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseHas('enquiries', ['name' => 'Kala Devi', 'treatment' => 'Dental implants']);
    }

    public function test_branches_have_tabs_with_open_status_and_old_location_links_redirect(): void
    {
        $this->get('/')->assertSee('role="tabpanel"', false)->assertSee('Kundrathur Main Branch');
        Branch::create(['name' => 'Second Branch', 'code' => 'SEC', 'is_active' => true]);
        $this->get('/')->assertSee('role="tablist"', false)->assertSee('Second Branch');
        $this->get('/contact')->assertOk()->assertSee('role="tabpanel"', false)->assertSee('Book here');
        $this->get('/locations/kundrathur-main-branch')->assertRedirect('/my-clinic/branches/kundrathur-main-branch')->assertStatus(301);

        $open = OpeningHours::isOpen([['days' => 'Monday – Saturday', 'time' => '9:30 AM – 9:00 PM']], Carbon::parse('2026-10-19 11:00'));   // a Monday
        $this->assertTrue($open);
        $this->assertFalse(OpeningHours::isOpen([['days' => 'Monday – Saturday', 'time' => '9:30 AM – 9:00 PM']], Carbon::parse('2026-10-18 11:00')));   // a Sunday
        $this->assertNull(OpeningHours::isOpen([['days' => 'whenever', 'time' => 'soon']]));
    }

    public function test_treatments_can_be_grouped_and_the_staff_branch_screen_still_works(): void
    {
        $this->get('/treatments')->assertOk()->assertSee('data-filter-group', false)->assertSee('Orthodontics');
        $this->get('/branches/create')->assertRedirect();   // the staff screen is not swallowed by the public /branches/{slug} page
    }

    public function test_articles_get_a_table_of_contents_and_sharing(): void
    {
        WebsiteArticle::create(['slug' => 'braces-or-clear-aligners', 'title' => 'Braces', 'excerpt' => 'x', 'body' => "## One\n\ntext\n\n## Two\n\ntext\n\n## Three\n\ntext", 'published_at' => now()->subDay(), 'is_published' => true]);
        $this->get('/blog/braces-or-clear-aligners')->assertOk()->assertSee('Share:')->assertSee('wa.me')->assertSee('In this article');
        $this->assertSame(['questions-to-ask-your-dentist' => 'Questions to ask your dentist'], ArticleFormatter::headings("## Questions to ask your dentist\n\n- one"));
    }

    public function test_home_numbers_are_real_and_nothing_is_shown_that_the_clinic_has_not_entered(): void
    {
        $this->get('/')->assertOk()->assertDontSee('data-count="4.9"', false)->assertDontSee('Patients treated');
        Setting::setMany(['site_patients_treated' => '2500', 'site_established' => (string) (now()->year - 3), 'site_google_cache' => json_encode(['rating' => 4.9, 'count' => 321, 'url' => null, 'reviews' => [['author' => 'Anu K', 'rating' => 5, 'text' => 'Very gentle doctor.', 'when' => 'a month ago']]])]);

        $this->get('/')->assertSee('data-count="2500"', false)->assertSee('Patients treated')->assertSee('data-count="3"', false)->assertSee('data-decimals="1"', false)
            ->assertSee('Read all reviews on Google')->assertSee('Anu K')->assertSee('class="gtrack', false);
    }

    public function test_before_and_after_smiles_need_consent_and_appear_only_when_live(): void
    {
        Storage::fake('public');
        $this->get('/')->assertDontSee('id="smiles"', false);

        $img = fn ($n) => UploadedFile::fake()->image($n, 900, 700);
        $this->actingAs($this->admin)->post('/website/cases', ['title' => 'Zirconia crowns', 'before' => $img('b.jpg'), 'after' => $img('a.jpg')])->assertSessionHasErrors('consent_given');
        $this->post('/website/cases', ['title' => 'Zirconia crowns', 'treatment' => 'Smile design', 'consent_given' => '1', 'is_active' => 1, 'before' => $img('b.jpg'), 'after' => $img('a.jpg')])->assertRedirect('/website/cases');
        $this->get('/website/cases')->assertOk()->assertSee('Zirconia crowns');

        auth()->logout();
        $this->get('/')->assertSee('id="smiles"', false)->assertSee('Zirconia crowns')->assertSee('ba-range', false)->assertSee('written consent');
        WebsiteCase::query()->update(['is_active' => false]);
        $this->get('/')->assertDontSee('id="smiles"', false);
    }

    public function test_payment_strip_shows_insurance_only_when_the_clinic_switches_it_on(): void
    {
        $this->get('/')->assertSee('EMI for bigger treatments')->assertSee('Same-day urgent care')->assertDontSee('Insurance accepted');
        Setting::setMany(['site_insurance' => '1']);
        $this->get('/')->assertSee('Insurance accepted');
    }

    public function test_doctor_cards_show_qualification_badges_and_languages_and_the_gallery_does_not_repeat_the_about_photo(): void
    {
        Doctor::factory()->create(['name' => 'Dr. Lang', 'is_active' => true, 'show_on_website' => true, 'qualifications' => 'BDS, MDS', 'languages' => 'Tamil, English']);
        $this->get('/team')->assertSee('class="badge-q"', false)->assertSee('Tamil · English');

        WebsitePhoto::create(['path' => 'images/haryadental/dr-harini-patient-orthodontics.jpg', 'caption' => 'Room', 'category' => 'clinic', 'is_active' => true]);
        WebsitePhoto::create(['path' => 'images/haryadental/happy-client-happy-doctor.jpg', 'caption' => 'Exam', 'category' => 'treatment', 'is_active' => true]);
        WebsitePhoto::create(['path' => 'images/haryadental/operatory-dr-harini-xray.jpg', 'caption' => 'Smile', 'category' => 'smile', 'is_active' => true]);
        WebsitePhoto::create(['path' => 'images/haryadental/clinic-inauguration-setup.jpg', 'caption' => 'Kids', 'category' => 'treatment', 'is_active' => true]);
        $html = $this->get('/')->getContent();
        $gallery = substr($html, strpos($html, 'id="gallery"'));
        $about = substr($html, strpos($html, 'id="about"'), strpos($html, 'id="treatments"') - strpos($html, 'id="about"'));
        $this->assertStringContainsString('clinic-inauguration-setup.jpg', $about);          // the first photo is the About picture…
        $this->assertStringNotContainsString('clinic-inauguration-setup.jpg', $gallery);     // …so the gallery leaves it out
    }

    public function test_pictures_uploaded_in_the_admin_are_the_ones_the_website_shows(): void
    {
        Storage::fake('public');
        $img = fn ($n) => UploadedFile::fake()->image($n, 1200, 900);

        $this->actingAs($this->admin)->put('/website', ['hero_image' => $img('hero.jpg'), 'about_image' => $img('about.jpg')])->assertSessionHasNoErrors();
        $hero = Setting::get('site_hero_image');
        $about = Setting::get('site_about_image');
        $this->assertStringStartsWith('website/', $hero);
        $this->assertStringStartsWith('website/', $about);
        Storage::disk('public')->assertExists([$hero, $about]);

        auth()->logout();
        $page = $this->get('/')->assertOk();
        $page->assertSee('hero-bg" src="'.$this->clinicMedia(SiteImages::url($hero)), false)->assertSee($this->clinicMedia(SiteImages::url($about)), false);

        $this->actingAs($this->admin)->put('/website', ['remove_hero_image' => 1, 'remove_about_image' => 1])->assertSessionHasNoErrors();
        $this->assertNull(Setting::get('site_hero_image'));
        $this->assertNull(Setting::get('site_about_image'));
        Storage::disk('public')->assertMissing($hero);
    }

    public function test_a_typed_rating_shows_on_the_home_page_when_both_parts_are_entered(): void
    {
        $this->actingAs($this->admin)->put('/website', ['site_rating_value' => '4.8', 'site_rating_count' => '120'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/')->assertSee('4.8')->assertSee('120 reviews');
    }
}
