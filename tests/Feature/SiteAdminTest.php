<?php

namespace Tests\Feature;

use App\Marketing\Site;
use App\Models\MarketingFaq;
use App\Models\MarketingPlan;
use App\Models\MarketingProduct;
use App\Models\SiteEnquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The platform owner's enquiry inbox and website editor. */
class SiteAdminTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::factory()->create(['is_super_admin' => true]);
    }

    private function enquiry(array $o = []): SiteEnquiry
    {
        $e = SiteEnquiry::create(array_merge(['type' => 'demo_request', 'status' => 'new', 'name' => 'Asha Rao', 'email' => 'asha@example.com', 'phone' => '999', 'organization' => 'Rao <b>Dental</b>', 'subject' => 'Demo request', 'message' => 'Two branches', 'product' => 'Clinic', 'source' => 'demo', 'fingerprint' => uniqid()], $o));
        $e->events()->create(['kind' => 'created', 'to_status' => 'new', 'created_at' => now()]);

        return $e;
    }

    public function test_only_the_platform_owner_may_open_the_admin_screens(): void
    {
        $e = $this->enquiry();
        $paths = ['/platform/website-enquiries', '/platform/website-enquiries/'.$e->id, '/platform/website', '/platform/website/faq', '/platform/website/pricing', '/platform/website/products'];
        foreach ($paths as $p) {
            $this->get($p)->assertRedirect();
            $this->actingAs(User::factory()->create())->get($p)->assertForbidden();
            auth()->logout();
        }
        $this->actingAs($this->owner());
        foreach ($paths as $p) {
            $this->get($p)->assertOk();
        }
    }

    public function test_the_list_shows_details_and_escapes_html(): void
    {
        $this->enquiry();
        $this->actingAs($this->owner())->get('/platform/website-enquiries')->assertOk()->assertSee('Asha Rao')->assertSee('Demo request')->assertSee('asha@example.com')
            ->assertSee('Rao &lt;b&gt;Dental&lt;/b&gt;', false)->assertDontSee('Rao <b>Dental</b>', false);
    }

    public function test_search_and_filters(): void
    {
        $this->enquiry();
        $this->enquiry(['name' => 'Ravi Kumar', 'email' => 'ravi@example.com', 'type' => 'general', 'status' => 'closed', 'message' => 'Hello', 'organization' => 'Ravi Co']);
        $this->actingAs($this->owner());

        $this->get('/platform/website-enquiries?q=ravi')->assertSee('Ravi Kumar')->assertDontSee('Asha Rao');
        $this->get('/platform/website-enquiries?status=closed')->assertSee('Ravi Kumar')->assertDontSee('Asha Rao');
        $this->get('/platform/website-enquiries?type=demo_request')->assertSee('Asha Rao')->assertDontSee('Ravi Kumar');
        $this->get('/platform/website-enquiries?q=nothing-matches')->assertSee('No enquiries match.');
        $this->get('/platform/website-enquiries?q=%25')->assertSee('No enquiries match.');   // a wildcard is searched literally
    }

    public function test_status_notes_and_follow_up_are_saved_with_history(): void
    {
        $e = $this->enquiry();
        $owner = $this->owner();
        $this->actingAs($owner);

        foreach (['contacted', 'qualified', 'converted', 'closed'] as $status) {
            $this->put("/platform/website-enquiries/{$e->id}/status", ['status' => $status])->assertSessionHas('success');
            $this->assertSame($status, $e->fresh()->status);
        }
        $this->put("/platform/website-enquiries/{$e->id}/status", ['status' => 'bogus'])->assertSessionHasErrors('status');
        $this->post("/platform/website-enquiries/{$e->id}/notes", ['note' => 'Called, will revert Monday'])->assertSessionHas('success');
        $this->post("/platform/website-enquiries/{$e->id}/notes", ['note' => ''])->assertSessionHasErrors('note');
        $this->put("/platform/website-enquiries/{$e->id}/follow-up", ['follow_up_on' => '2030-01-15'])->assertSessionHas('success');
        $this->assertSame('2030-01-15', $e->fresh()->follow_up_on->format('Y-m-d'));

        $this->get("/platform/website-enquiries/{$e->id}")->assertOk()->assertSee('Called, will revert Monday')->assertSee('History')->assertSee($owner->name)->assertSee('Closed');
        $kinds = $e->events()->pluck('kind')->all();
        $this->assertContains('status', $kinds);
        $this->assertContains('note', $kinds);
        $this->assertContains('follow_up', $kinds);
        $this->assertSame(4, $e->events()->where('kind', 'status')->count());
    }

    public function test_settings_update_branding_contact_and_legal_text_on_the_public_site(): void
    {
        $this->actingAs($this->owner())->put('/platform/website', [
            'brand_name' => 'Nova Soft', 'brand_tagline' => 'Tagline here', 'brand_color' => '#112233', 'brand_accent' => '#445566', 'brand_glyph' => 'orbit',
            'contact_email' => 'hello@nova.example', 'contact_phone' => '+91 1', 'contact_whatsapp' => '+91 90000 00009', 'contact_address' => '1 Road', 'contact_hours' => '9-5',
            'contact_notify_email' => 'sales@nova.example', 'company_legal_name' => 'Nova Pvt Ltd', 'about_vision' => 'Our new vision', 'about_mission' => 'Our new mission',
            'legal_privacy' => "## Hello\nPrivacy text", 'legal_terms' => 'Terms text',
        ])->assertSessionHas('success');

        auth()->logout();
        $this->get('/')->assertSee('Nova Soft')->assertSee('--brand: #112233', false)->assertSee('Nova Pvt Ltd');
        $this->get('/about')->assertSee('Our new vision')->assertSee('Our new mission');
        $this->get('/contact')->assertSee('hello@nova.example')->assertSee('wa.me/919000000009', false)->assertSee('1 Road');
        $this->get('/privacy-policy')->assertSee('<h2>Hello</h2>', false)->assertSee('Privacy text');
        $this->assertSame('sales@nova.example', Site::get('contact.notify_email'));
    }

    public function test_settings_are_validated_and_legal_text_is_escaped(): void
    {
        $this->actingAs($this->owner());
        $base = ['brand_name' => 'X', 'brand_color' => '#112233', 'brand_accent' => '#445566', 'brand_glyph' => 'hex'];
        $this->put('/platform/website', ['brand_color' => 'red'] + $base)->assertSessionHasErrors('brand_color');
        $this->put('/platform/website', ['brand_glyph' => 'nope'] + $base)->assertSessionHasErrors('brand_glyph');
        $this->put('/platform/website', ['contact_email' => 'bad'] + $base)->assertSessionHasErrors('contact_email');
        $this->put('/platform/website', ['brand_name' => ''] + $base)->assertSessionHasErrors('brand_name');

        $this->put('/platform/website', ['legal_terms' => '<script>alert(1)</script>'] + $base)->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/terms-and-conditions')->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }

    public function test_faq_can_be_added_edited_hidden_and_removed(): void
    {
        $this->actingAs($this->owner());
        $existing = MarketingFaq::query()->orderBy('sort')->get();
        $rows = [['id' => $existing[0]->id, 'question' => 'Edited question?', 'answer' => 'Edited answer.', 'published' => '1'], ['id' => $existing[1]->id, 'question' => 'Hidden one?', 'answer' => 'Hidden answer.'], ['id' => '', 'question' => 'Brand new?', 'answer' => 'Brand new answer.', 'published' => '1']];
        $this->put('/platform/website/faq', ['rows' => $rows])->assertSessionHas('success');

        $this->assertSame(3, MarketingFaq::count());   // the rest were removed
        auth()->logout();
        $this->get('/faq')->assertSee('Edited question?')->assertSee('Brand new?')->assertDontSee('Hidden one?');
    }

    public function test_plans_can_be_added_and_drive_the_pricing_page_and_comparison(): void
    {
        $this->actingAs($this->owner());
        $rows = [
            ['id' => '', 'name' => 'Lite', 'price' => '₹499', 'period' => 'per month', 'demo_amount' => 499, 'description' => 'Small', 'features' => "One\nTwo", 'published' => '1'],
            ['id' => '', 'name' => 'Max', 'price' => 'Custom', 'period' => 'quote', 'demo_amount' => 0, 'description' => 'Big', 'features' => "One\nTwo\nThree", 'published' => '1'],
        ];
        $this->put('/platform/website/pricing', ['rows' => $rows, 'highlight' => '1'])->assertSessionHas('success');
        $this->assertSame(2, MarketingPlan::count());
        $this->assertTrue(MarketingPlan::where('name', 'Max')->first()->highlight);

        auth()->logout();
        $this->get('/pricing')->assertSee('Lite')->assertSee('₹499')->assertSee('Max')->assertSee('Three')->assertSee('Plan comparison');
    }

    public function test_products_can_be_created_and_edited(): void
    {
        $this->actingAs($this->owner());
        $this->post('/platform/website/products', ['name' => 'Gym Manager', 'status' => 'upcoming', 'icon' => 'orbit', 'tagline' => 'Memberships', 'summary' => 'Planned.', 'sort' => 9, 'published' => '1'])->assertRedirect();
        $p = MarketingProduct::where('name', 'Gym Manager')->firstOrFail();
        $this->assertSame('gym-manager', $p->slug);

        $this->put('/platform/website/products/'.$p->id, ['name' => 'Gym Manager Pro', 'status' => 'live', 'icon' => 'orbit', 'features' => "Members | Track members\nBilling | Collect fees", 'modules' => "A\nB", 'sort' => 9, 'published' => '1'])->assertSessionHas('success');

        auth()->logout();
        $this->get('/products/gym-manager')->assertOk()->assertSee('Gym Manager Pro')->assertSee('Track members');
        $this->get('/products')->assertSee('Gym Manager Pro');
    }

    public function test_existing_clinic_product_icons_survive_an_edit(): void
    {
        $this->actingAs($this->owner());
        $p = MarketingProduct::where('slug', 'clinic-management')->firstOrFail();
        $features = collect($p->features)->map(fn ($f) => $f['title'].' | '.$f['text'])->implode("\n");
        $this->put('/platform/website/products/'.$p->id, ['name' => $p->name, 'status' => 'live', 'icon' => 'hex', 'features' => $features, 'sort' => 1, 'published' => '1'])->assertSessionHas('success');
        $this->assertSame('calendar', collect($p->fresh()->features)->firstWhere('title', 'Appointments')['icon']);
    }

    public function test_the_migration_imported_nothing_twice_and_seeded_content(): void
    {
        $this->assertSame(1, MarketingProduct::count());
        $this->assertGreaterThanOrEqual(8, MarketingFaq::count());
        $this->assertSame(0, MarketingPlan::count());
        $this->assertSame('YOUR BRAND', Site::name());
    }
}
