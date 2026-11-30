<?php

namespace Tests\Feature;

use App\Models\MarketingMedia;
use App\Models\MarketingPage;
use App\Models\PlatformActivity;
use App\Models\SiteEnquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The Website management section of the platform panel: pages (draft, preview, publish), SEO, images, enquiry export and the change log. */
class WebsiteManagementTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::factory()->create(['is_super_admin' => true]);
    }

    private function page(string $slug): MarketingPage
    {
        return MarketingPage::query()->where('slug', $slug)->firstOrFail();
    }

    private function draft(MarketingPage $page, array $fields, string $title = null): void
    {
        $f = [];
        foreach ($fields as $k => $v) {
            $f[str_replace('.', '__', $k)] = $v;
        }
        $this->put('/platform/website/pages/'.$page->id.'/draft', ['title' => $title ?? $page->title, 'f' => $f])->assertSessionHasNoErrors();
    }

    public function test_every_system_page_has_a_row_and_the_editor_lists_them(): void
    {
        foreach (['home', 'features', 'solutions', 'about', 'pricing', 'contact', 'demo', 'faq', 'privacy', 'terms'] as $slug) {
            $this->assertTrue($this->page($slug)->isPublished(), $slug);
        }
        $this->actingAs($this->owner())->get('/platform/website/pages')->assertOk()->assertSee('Home')->assertSee('Privacy Policy');
    }

    public function test_only_the_platform_owner_reaches_website_management(): void
    {
        $home = $this->page('home');
        $m = MarketingMedia::query()->create(['title' => 'x', 'path' => 'website/x.png', 'mime' => 'image/png', 'size' => 1]);
        $get = ['/platform/website/pages', '/platform/website/pages/create', "/platform/website/pages/{$home->id}/edit", "/platform/website/pages/{$home->id}/preview", '/platform/website/media', '/platform/website/changes', '/platform/website-enquiries-export'];
        $write = [
            ['post', '/platform/website/pages', ['title' => 'X']], ['put', "/platform/website/pages/{$home->id}/draft", ['title' => 'X']],
            ['post', "/platform/website/pages/{$home->id}/publish", ['confirm' => 1]], ['post', "/platform/website/pages/{$home->id}/unpublish", ['confirm' => 1]],
            ['put', "/platform/website/pages/{$home->id}/seo", []], ['delete', "/platform/website/pages/{$home->id}", []],
            ['post', '/platform/website/media', []], ['put', "/platform/website/media/{$m->id}", ['title' => 'y']], ['delete', "/platform/website/media/{$m->id}", []],
        ];

        // Signed out: sent to sign in. A clinic user (not the platform owner): forbidden. Nothing changes.
        foreach ($get as $p) {
            $this->get($p)->assertRedirect();
        }
        foreach ($write as [$method, $path, $data]) {
            $this->{$method}($path, $data)->assertRedirect();
        }
        $this->actingAs(User::factory()->create());
        foreach ($get as $p) {
            $this->get($p)->assertForbidden();
        }
        foreach ($write as [$method, $path, $data]) {
            $this->{$method}($path, $data)->assertForbidden();
        }
        $this->assertNull($home->fresh()->draft);
        $this->assertTrue(MarketingMedia::query()->whereKey($m->id)->exists());
    }

    public function test_a_draft_does_not_change_the_live_page_until_it_is_published(): void
    {
        $home = $this->page('home');
        $this->actingAs($this->owner());
        $this->draft($home, ['hero.heading' => 'A brand new *headline*', 'hero.lead' => 'Fresh lead text.']);

        $this->assertTrue($home->fresh()->hasUnpublishedChanges());
        auth()->logout();
        $this->get('/')->assertDontSee('A brand new')->assertSee('Check-in to checkout');

        // Preview (owner only) shows the draft and tells search engines not to index it.
        $this->actingAs($this->owner())->get("/platform/website/pages/{$home->id}/preview")->assertOk()->assertSee('A brand new <em>headline</em>', false)->assertSee('Preview of the unpublished draft')->assertSee('noindex', false);

        // Publishing needs the confirmation.
        $this->post("/platform/website/pages/{$home->id}/publish", [])->assertSessionHasErrors('confirm');
        $this->assertNull($home->fresh()->published_by);
        $this->post("/platform/website/pages/{$home->id}/publish", ['confirm' => 1])->assertSessionHas('success');
        $this->assertNull($home->fresh()->draft);
        auth()->logout();
        $this->get('/')->assertOk()->assertSee('A brand new <em>headline</em>', false)->assertSee('Fresh lead text.')->assertDontSee('Preview of the unpublished draft');
    }

    public function test_wording_is_escaped_and_cannot_inject_script(): void
    {
        $home = $this->page('home');
        $this->actingAs($this->owner());
        $this->draft($home, ['hero.heading' => '<script>alert(1)</script> *bold*', 'hero.lead' => '<img src=x onerror=alert(1)>']);
        $this->post("/platform/website/pages/{$home->id}/publish", ['confirm' => 1]);
        auth()->logout();
        $this->get('/')->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('<img src=x', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_the_draft_can_be_discarded_and_over_long_text_is_rejected(): void
    {
        $about = $this->page('about');
        $this->actingAs($this->owner());
        $this->draft($about, ['vision' => 'Draft vision']);
        $this->post("/platform/website/pages/{$about->id}/discard")->assertSessionHas('success');
        $this->assertNull($about->fresh()->draft);

        $this->put("/platform/website/pages/{$about->id}/draft", ['title' => 'About', 'f' => ['heading' => str_repeat('x', 301)]])->assertSessionHasErrors('f.heading');
    }

    public function test_a_page_can_be_taken_offline_and_the_home_page_cannot(): void
    {
        $about = $this->page('about');
        $this->actingAs($this->owner());
        $this->post("/platform/website/pages/{$about->id}/unpublish", [])->assertSessionHasErrors('confirm');
        $this->post("/platform/website/pages/{$about->id}/unpublish", ['confirm' => 1])->assertSessionHas('success');
        auth()->logout();
        $this->get('/about')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/about');

        $this->actingAs($this->owner())->post('/platform/website/pages/'.$this->page('home')->id.'/unpublish', ['confirm' => 1])->assertStatus(422);
        $this->assertSame('published', $this->page('home')->status);
    }

    public function test_seo_fields_appear_on_the_page_and_noindex_drops_it_from_the_sitemap(): void
    {
        $about = $this->page('about');
        $this->actingAs($this->owner())->put("/platform/website/pages/{$about->id}/seo", [
            'meta_title' => 'About our company', 'meta_description' => 'A custom description.', 'og_title' => 'Share title', 'og_description' => 'Share text',
            'canonical_url' => 'https://example.com/about', 'show_in_nav' => 1, 'nav_label' => 'About', 'sort' => 60,
        ])->assertSessionHas('success');
        auth()->logout();
        $this->get('/about')->assertSee('<title>About our company</title>', false)->assertSee('content="A custom description."', false)->assertSee('property="og:title" content="Share title"', false)
            ->assertSee('rel="canonical" href="https://example.com/about"', false)->assertDontSee('name="robots"', false);
        $this->get('/sitemap.xml')->assertSee('/about');

        $this->actingAs($this->owner())->put("/platform/website/pages/{$about->id}/seo", ['noindex' => 1, 'canonical_url' => 'http://insecure.example'])->assertSessionHasErrors('canonical_url');
        $this->put("/platform/website/pages/{$about->id}/seo", ['noindex' => 1])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/about')->assertSee('name="robots" content="noindex, nofollow"', false);
        $this->get('/sitemap.xml')->assertDontSee('/about');
    }

    public function test_the_whole_site_can_be_hidden_from_search_engines(): void
    {
        $this->get('/robots.txt')->assertSee('Allow: /');
        $this->actingAs($this->owner())->put('/platform/website', ['brand_name' => 'X', 'brand_color' => '#112233', 'brand_accent' => '#445566', 'brand_glyph' => 'hex', 'seo_allow_indexing' => '0'])->assertSessionHas('success');
        auth()->logout();
        $this->get('/robots.txt')->assertSee('Disallow: /')->assertDontSee('Sitemap');
    }

    public function test_custom_pages_follow_a_draft_then_publish_flow_and_cannot_take_reserved_addresses(): void
    {
        $this->actingAs($this->owner());
        $this->post('/platform/website/pages', ['title' => 'Security overview', 'slug' => ''])->assertSessionHasNoErrors();
        $page = $this->page('security-overview');
        $this->assertSame('custom', $page->kind);
        $this->assertSame('draft', $page->status);

        $this->get('/p/security-overview')->assertNotFound();   // not live yet
        $this->put("/platform/website/pages/{$page->id}/draft", ['title' => 'Security overview', 'f' => ['body' => "## Heading one\nA paragraph."]]);
        $this->post("/platform/website/pages/{$page->id}/publish", ['confirm' => 1]);
        $this->put("/platform/website/pages/{$page->id}/seo", ['slug' => 'security-overview', 'show_in_nav' => 1, 'nav_label' => 'Security', 'sort' => 100]);
        auth()->logout();
        $this->get('/p/security-overview')->assertOk()->assertSee('<h2>Heading one</h2>', false)->assertSee('A paragraph.');
        $this->get('/')->assertSee('/p/security-overview', false);
        $this->get('/sitemap.xml')->assertSee('/p/security-overview');

        $this->actingAs($this->owner());
        foreach (['login', 'platform', 'api', 'features', 'home'] as $bad) {
            $this->post('/platform/website/pages', ['title' => 'Bad '.$bad, 'slug' => $bad])->assertSessionHasErrors('slug');
        }
        $this->post('/platform/website/pages', ['title' => 'Dup', 'slug' => 'security-overview'])->assertSessionHasErrors('slug');
        $this->delete("/platform/website/pages/{$page->id}")->assertRedirect();
        $this->assertDatabaseMissing('marketing_pages', ['id' => $page->id]);
        $this->delete('/platform/website/pages/'.$this->page('home')->id)->assertStatus(422);
    }

    public function test_images_are_validated_stored_under_a_random_name_and_served_safely(): void
    {
        Storage::fake('public');
        $this->actingAs($this->owner());

        $this->post('/platform/website/media', ['file' => UploadedFile::fake()->image('Hero Shot.png', 800, 500), 'title' => 'Hero', 'alt' => 'A hero'])->assertSessionHasNoErrors();
        $m = MarketingMedia::query()->firstOrFail();
        $this->assertSame('image/png', $m->mime);
        $this->assertSame(800, $m->width);
        $this->assertStringStartsWith('website/', $m->path);
        $this->assertStringNotContainsString('Hero', $m->path);
        Storage::disk('public')->assertExists($m->path);

        auth()->logout();
        $res = $this->get($m->url())->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('image/png', $res->headers->get('Content-Type'));
        $this->get('/media/'.$m->id.'/anything.png')->assertOk();   // the name segment is cosmetic: the id decides
        $this->get('/media/999/x.png')->assertNotFound();
    }

    public function test_unsafe_or_oversized_uploads_are_refused(): void
    {
        Storage::fake('public');
        $this->actingAs($this->owner());
        $bad = [
            UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('shell.php', '<?php system($_GET["c"]);'),
            UploadedFile::fake()->createWithContent('image.png', '<?php echo 1;'),   // wrong content behind an image name
            UploadedFile::fake()->image('big.png', 800, 500)->size(5000),
            UploadedFile::fake()->image('tiny.png', 4, 4),
        ];
        foreach ($bad as $file) {
            $this->post('/platform/website/media', ['file' => $file])->assertSessionHasErrors('file');
        }
        $this->assertSame(0, MarketingMedia::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_an_image_in_use_cannot_be_deleted_and_an_unused_one_can(): void
    {
        Storage::fake('public');
        $this->actingAs($this->owner());
        $this->post('/platform/website/media', ['file' => UploadedFile::fake()->image('a.png', 100, 100)]);
        $m = MarketingMedia::query()->firstOrFail();
        $this->put('/platform/website/pages/'.$this->page('about')->id.'/seo', ['og_image_id' => $m->id])->assertSessionHasNoErrors();

        $this->delete("/platform/website/media/{$m->id}")->assertSessionHasErrors('media');
        Storage::disk('public')->assertExists($m->path);

        $this->put('/platform/website/pages/'.$this->page('about')->id.'/seo', ['og_image_id' => ''])->assertSessionHasNoErrors();
        $this->delete("/platform/website/media/{$m->id}")->assertSessionHas('success');
        Storage::disk('public')->assertMissing($m->path);
    }

    public function test_a_chosen_hero_image_replaces_the_default_picture(): void
    {
        Storage::fake('public');
        $this->actingAs($this->owner());
        $this->post('/platform/website/media', ['file' => UploadedFile::fake()->image('hero.png', 1200, 800), 'alt' => 'Our own hero']);
        $m = MarketingMedia::query()->firstOrFail();
        $home = $this->page('home');
        $this->draft($home, ['hero.image' => (string) $m->id]);
        $this->post("/platform/website/pages/{$home->id}/publish", ['confirm' => 1]);
        auth()->logout();
        $this->get('/')->assertSee($m->url(), false)->assertSee('Our own hero');
    }

    public function test_the_enquiry_export_is_a_filtered_csv_with_formulas_neutralised(): void
    {
        SiteEnquiry::create(['type' => 'demo_request', 'status' => 'new', 'name' => '=HYPERLINK("http://evil")', 'email' => 'a@example.com', 'organization' => 'Alpha Clinic', 'clinic_type' => 'Dental', 'doctors' => 3, 'branches' => 2, 'fingerprint' => 'a']);
        SiteEnquiry::create(['type' => 'general', 'status' => 'closed', 'name' => 'Other Person', 'email' => 'b@example.com', 'fingerprint' => 'b']);
        $this->actingAs($this->owner());

        $res = $this->get('/platform/website-enquiries-export?status=new')->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('Alpha Clinic', $csv);
        $this->assertStringContainsString('Dental', $csv);
        $this->assertStringNotContainsString('Other Person', $csv);
        $this->assertStringNotContainsString('"=HYPERLINK', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertDatabaseHas('platform_activity', ['event' => 'website.enquiries.exported']);
    }

    public function test_important_changes_are_written_to_the_change_log(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);
        $home = $this->page('home');
        $this->draft($home, ['hero.lead' => 'Changed.']);
        $this->post("/platform/website/pages/{$home->id}/publish", ['confirm' => 1]);
        $this->put('/platform/website/faq', ['rows' => [['question' => 'Q?', 'answer' => 'A.', 'published' => '1']]]);

        $events = PlatformActivity::query()->where('event', 'like', 'website.%')->pluck('event')->all();
        foreach (['website.page.draft', 'website.page.published', 'website.faq'] as $e) {
            $this->assertContains($e, $events);
        }
        $this->assertSame($owner->id, PlatformActivity::query()->where('event', 'website.page.published')->value('user_id'));
        $this->get('/platform/website/changes')->assertOk()->assertSee('Published Home');
    }

    public function test_the_public_site_never_shows_clinic_data_and_has_no_payment_flow(): void
    {
        foreach (['/', '/features', '/pricing', '/request-a-demo', '/contact', '/faq', '/about', '/solutions'] as $path) {
            $html = (string) $this->get($path)->assertOk()->getContent();
            foreach (['razorpay', 'Pay now', 'card number', 'cvv'] as $word) {
                $this->assertStringNotContainsStringIgnoringCase($word, $html, "{$path} mentions {$word}");
            }
        }
        $this->get('/demo-checkout')->assertRedirect('/pricing/request-quotation');
    }
}
