<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Enquiry;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Setting;
use App\Models\User;
use App\Models\WebsitePhoto;
use App\Models\WebsiteTreatment;
use App\Support\OpeningHours;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsesClinicAddress;
use Tests\TestCase;

/** The public website: what it shows comes from the system, never from invented text. */
class WebsiteTest extends TestCase
{
    use UsesClinicAddress;
    use RefreshDatabase;

    private Branch $main;

    private Branch $second;

    protected function setUp(): void
    {
        parent::setUp();
        Organization::query()->update(['primary_specialty' => 'dental', 'specialty_state' => 'confirmed']);   // these tests describe a dental clinic's starter site
        $this->seed(RolesAndPermissionsSeeder::class);
        Branch::query()->delete();   // the system's default branch: these tests set up their own
        $this->main = Branch::create(['name' => 'Kundrathur Main Branch', 'code' => 'KUN', 'address' => '51A Main Road, Kundrathur', 'phone' => '+91 90000 00001', 'is_active' => true,
            'hours' => [['days' => 'Monday – Saturday', 'time' => '9:30 AM – 9:00 PM'], ['days' => 'Sunday', 'time' => '10:00 AM – 2:00 PM']], 'facilities' => ['Digital X-ray'], 'landmark' => 'Near the church']);
        $this->second = Branch::create(['name' => 'Sikkarayapuram Branch', 'code' => 'SIK', 'address' => '310 Kundrathur Road', 'phone' => '+91 90000 00002', 'is_active' => true]);
    }

    private function doctor(array $over = []): Doctor
    {
        return Doctor::factory()->create(array_merge(['is_active' => true, 'show_on_website' => true], $over));
    }

    // ═══ the home page ═══

    public function test_every_page_renders(): void
    {
        $this->doctor();
        foreach (['/', '/about', '/treatments', '/treatments/root-canal-treatment', '/team', '/contact', '/sitemap.xml'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_the_home_page_is_built_from_the_branches_not_typed_in(): void
    {
        $page = $this->get('/')->assertOk();

        $page->assertSee('Kundrathur Main Branch')->assertSee('Sikkarayapuram Branch')->assertSee('51A Main Road, Kundrathur')->assertSee('Near the church')
            ->assertSee('Digital X-ray')->assertSee('9:30 AM – 9:00 PM')->assertSee('+91 90000 00001')->assertSee('Two branches');
        $page->assertDontSee('Branch 1')->assertDontSee('Branch 2')->assertDontSee('Flagship');
        $page->assertSee('<option value="'.$this->main->id.'"', false)->assertSee('<option value="'.$this->second->id.'"', false);
    }

    public function test_the_wording_follows_the_number_of_branches(): void
    {
        $this->second->update(['show_on_website' => false]);
        $page = $this->get('/')->assertOk();
        $page->assertSee('Our clinic')->assertDontSee('Two branches')->assertDontSee('Sikkarayapuram Branch');
        $page->assertDontSee('<select class="select" id="main-branch"', false)->assertSee('type="hidden" name="branch_id"', false);   // one branch: nothing to choose

        $third = Branch::create(['name' => 'Third Branch', 'code' => 'THR', 'is_active' => true]);
        $this->second->update(['show_on_website' => true]);
        $this->get('/')->assertSee('Three branches');
        $this->assertNotNull($third);
    }

    public function test_hidden_and_closed_branches_are_not_shown(): void
    {
        $this->second->update(['is_active' => false]);
        $this->main->update(['show_on_website' => false]);

        $this->get('/')->assertOk()->assertDontSee('Sikkarayapuram Branch')->assertDontSee('Kundrathur Main Branch');
    }

    public function test_staff_links_are_not_on_the_public_website(): void
    {
        $page = $this->get('/')->assertOk();
        $page->assertDontSee('Staff &amp; Doctor Portal', false)->assertDontSee('Staff & Doctor Portal', false)->assertDontSee('Admin Panel')->assertDontSee('/portal')->assertDontSee('/admin');
        foreach (['/about', '/contact', '/treatments'] as $url) {
            $this->get($url)->assertDontSee('/portal')->assertDontSee('Admin Panel');
        }

        // the staff reach the system through their own address
        $this->get('/admin')->assertRedirect(route('login'));
        $this->get('/portal')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/admin')->assertRedirect(route('dashboard'));
    }

    public function test_nothing_is_invented_when_the_clinic_has_not_entered_it(): void
    {
        Branch::query()->delete();
        Branch::create(['name' => 'Bare Branch', 'code' => 'BARE', 'is_active' => true]);

        $page = $this->get('/')->assertOk();
        foreach (['9597815229', '95978', '+91 7', '4.9', '10,000', '#1 Rated', 'Lifetime', 'years of experience', 'Rajesh Kumar', 'Established'] as $claim) {
            $page->assertDontSee($claim, false);
        }
        $page->assertDontSee('tel:+', false)->assertDontSee('wa.me', false)->assertDontSee('AggregateRating', false);
    }

    public function test_the_clinics_own_contact_details_and_words_appear(): void
    {
        Setting::setMany([
            'hospital_name' => 'Harya Dental Care & Aesthetics', 'site_tagline' => 'Smiles done right for everyone', 'site_intro' => 'Our own intro sentence.', 'site_location' => 'Kundrathur, Chennai',
            'site_about' => "First paragraph of our story.\n\nSecond paragraph of our story.", 'site_whatsapp' => '919876500000', 'site_public_phone' => '+91 98765 00000',
            'site_public_email' => 'hello@clinic.test', 'site_instagram' => 'https://instagram.com/harya', 'site_established' => '2022',
        ]);

        $page = $this->get('/')->assertOk();
        $page->assertSee('Harya Dental Care &amp; Aesthetics', false)->assertSee('Smiles done right')->assertSee('for everyone')->assertSee('Our own intro sentence.')->assertSee('First paragraph of our story.')
            ->assertSee('+91 98765 00000')->assertSee('wa.me/919876500000', false)->assertSee('hello@clinic.test')->assertSee('https://instagram.com/harya', false)->assertSee('2022');
        $this->get('/about')->assertSee('Second paragraph of our story.');
    }

    public function test_a_rating_shows_only_when_both_parts_are_entered(): void
    {
        Setting::setMany(['site_rating_value' => '4.8']);
        $this->get('/')->assertDontSee('4.8')->assertDontSee('AggregateRating', false);

        Setting::setMany(['site_rating_value' => '4.8', 'site_rating_count' => '120']);
        $this->get('/')->assertSee('4.8')->assertSee('120')->assertDontSee('AggregateRating', false);   // a clinic rating its own page is not eligible for Google's star snippets, so it stays out of the data
    }

    public function test_the_review_button_uses_the_clinics_google_link_or_a_maps_search(): void
    {
        $this->get('/')->assertSee('google.com/maps/search', false);
        Setting::setMany(['site_review_url' => 'https://g.page/r/abc/review']);
        $this->get('/')->assertSee('https://g.page/r/abc/review', false);
    }

    public function test_search_engine_data_describes_each_branch_with_parsed_hours(): void
    {
        $page = $this->get('/')->assertOk()->assertSee('application/ld+json', false)->assertSee('"@type":"Dentist"', false);
        $page->assertSee('"telephone":"+91 90000 00001"', false)->assertSee('"opens":"09:30"', false)->assertSee('"closes":"21:00"', false)->assertSee('"dayOfWeek":"Sunday"', false);
    }

    // ═══ opening hours parsing ═══

    public function test_opening_hours_are_understood(): void
    {
        $this->assertSame([
            ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'], 'opens' => '09:30', 'closes' => '21:00'],
            ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'Sunday', 'opens' => '10:00', 'closes' => '14:00'],
        ], OpeningHours::schema([['days' => 'Monday – Saturday', 'time' => '9:30 AM – 9:00 PM'], ['days' => 'Sunday', 'time' => '10:00 AM – 2:00 PM']]));
        $this->assertSame('12:00', OpeningHours::schema([['days' => 'Mon-Fri', 'time' => '12 PM – 3 PM']])[0]['opens']);
        $this->assertSame('00:30', OpeningHours::schema([['days' => 'Sat', 'time' => '12:30 AM – 1 AM']])[0]['opens']);
        $this->assertSame([], OpeningHours::schema([['days' => 'By appointment', 'time' => 'ask us']]));
    }

    // ═══ doctors ═══

    public function test_only_doctors_marked_for_the_website_appear_in_order(): void
    {
        $this->doctor(['name' => 'Dr. Second', 'website_order' => 2, 'qualifications' => 'BDS, MDS', 'experience_years' => 7, 'bio' => 'Loves root canals.']);
        $this->doctor(['name' => 'Dr. First', 'website_order' => 1, 'specialization' => 'Orthodontist']);
        $this->doctor(['name' => 'Dr. Hidden', 'show_on_website' => false]);
        $this->doctor(['name' => 'Dr. Inactive', 'is_active' => false]);
        $this->doctor(['name' => 'Dr. Deleted'])->delete();

        $page = $this->get('/team')->assertOk();
        $page->assertSeeInOrder(['Dr. First', 'Dr. Second'])->assertSee('Orthodontist')->assertSee('BDS')->assertSee('MDS')->assertSee('7 years of experience')->assertSee('Loves root canals.');
        $page->assertDontSee('Dr. Hidden')->assertDontSee('Dr. Inactive')->assertDontSee('Dr. Deleted');
        $this->get('/')->assertSee('Dr. First')->assertDontSee('Dr. Hidden');
    }

    public function test_no_doctors_are_shown_until_the_clinic_adds_them(): void
    {
        $this->get('/team')->assertOk()->assertDontSee('Dr. Surya')->assertSee('being prepared');
        $this->get('/team/dr-surya')->assertNotFound();
        $this->doctor(['name' => 'Dr. Own']);
        $this->get('/team')->assertSee('Dr. Own');
    }

    public function test_a_doctors_photo_is_shown_when_uploaded(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('website/doctorphoto.webp', 'x');
        $this->doctor(['name' => 'Dr. Photo', 'photo_path' => 'website/doctorphoto.webp']);

        $this->get('/team')->assertSee('/site-media/doctorphoto.webp', false);
    }

    // ═══ treatments ═══

    public function test_starter_treatments_are_used_until_the_clinic_writes_its_own(): void
    {
        $this->get('/treatments')->assertOk()->assertSee('Root canal treatment')->assertSee('Dental implants')->assertSee('Kids dentistry');
        $this->get('/treatments/dental-implants')->assertOk()->assertSee('titanium post')->assertSee('Am I suitable for an implant?')->assertSee('FAQPage', false)->assertSee('MedicalProcedure', false);
        $this->get('/treatments/not-a-treatment')->assertNotFound();
    }

    public function test_the_clinics_own_treatments_replace_the_starters(): void
    {
        WebsiteTreatment::create(['slug' => 'laser-gum-care', 'title' => 'Laser gum care', 'icon' => 'bi-stars', 'summary' => 'Gentle gum treatment.', 'body' => "First para.\n\nSecond para.", 'benefits' => ['Less bleeding', 'Quick healing'], 'sort_order' => 1, 'is_active' => true]);
        WebsiteTreatment::create(['slug' => 'secret', 'title' => 'Switched off', 'icon' => 'bi-stars', 'summary' => 'Hidden.', 'sort_order' => 2, 'is_active' => false]);

        $this->get('/treatments')->assertOk()->assertSee('Laser gum care')->assertDontSee('Root canal treatment')->assertDontSee('Switched off');
        $this->get('/treatments/laser-gum-care')->assertOk()->assertSee('First para.')->assertSee('Second para.')->assertSee('Less bleeding')->assertSee('Enquire about Laser gum care');
        $this->get('/treatments/secret')->assertNotFound();
        $this->get('/treatments/root-canal-treatment')->assertNotFound();
        $this->get('/')->assertSee('Laser gum care');
    }

    public function test_the_sitemap_lists_the_pages_and_each_treatment(): void
    {
        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('content-type', 'application/xml')->getContent();

        $this->assertStringContainsString($this->clinicUrl('/treatments/root-canal-treatment'), $xml);
        $this->assertStringContainsString($this->clinicUrl('/contact'), $xml);
        $this->assertStringNotContainsString('/gallery', $xml);   // no photos uploaded yet
        WebsitePhoto::create(['path' => 'website/a.webp', 'category' => 'clinic', 'is_active' => true]);
        $this->assertStringContainsString($this->clinicUrl('/gallery'), $this->get('/sitemap.xml')->getContent());
    }

    // ═══ gallery ═══

    public function test_the_gallery_exists_only_with_photos_and_filters_by_category(): void
    {
        $this->get('/gallery')->assertNotFound();   // no photos uploaded yet

        WebsitePhoto::create(['path' => 'website/one.webp', 'caption' => 'Reception', 'category' => 'clinic', 'is_active' => true]);
        WebsitePhoto::create(['path' => 'website/two.webp', 'caption' => 'The team', 'category' => 'team', 'is_active' => true]);
        WebsitePhoto::create(['path' => 'website/off.webp', 'caption' => 'Hidden one', 'category' => 'clinic', 'is_active' => false]);

        $page = $this->get('/gallery')->assertOk();
        $page->assertSee('Reception')->assertSee('The team')->assertDontSee('Hidden one')->assertSee('data-filter="team"', false)->assertSee('Our clinic')->assertSee('Our team');
    }

    // ═══ pictures ═══

    public function test_uploaded_pictures_are_served_safely(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('website/abc123.webp', 'image-bytes');
        Storage::disk('public')->put('secret.txt', 'private');

        $this->get('/site-media/abc123.webp')->assertOk();
        $this->get('/site-media/missing.webp')->assertNotFound();
        $this->get('/site-media/..%2Fsecret.txt')->assertNotFound();
        $this->get('/site-media/secret.txt')->assertNotFound();
        $this->get('/site-media/evil.php')->assertNotFound();
    }

    public function test_the_clinics_own_home_picture_replaces_the_stock_one(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('website/hero.webp', 'x');

        $this->get('/')->assertDontSee('hero-bg', false);   // no picture uploaded: no hero photo, and nothing stands in for it
        Setting::setMany(['site_hero_image' => 'website/hero.webp', 'site_about_image' => 'website/about.webp']);
        Storage::disk('public')->put('website/about.webp', 'x');
        $media = fn ($f) => $this->clinicMedia(route('site.media', ['file' => $f, 'v' => substr(md5('website/'.$f), 0, 6)]));
        $this->get('/')->assertSee('hero-bg" src="'.$media('hero.webp'), false)->assertSee('og:image" content="'.$media('hero.webp'), false)->assertSee('about-media', false)->assertSee($media('about.webp'), false);
    }

    // ═══ enquiries from the website ═══

    private function send(array $over = [])
    {
        return $this->postJson('/enquiry', array_merge(['name' => 'Anbu Selvan', 'phone' => '9876543210', 'branch_id' => $this->main->id, 'treatment' => 'Dental implants', 'message' => 'Missing back tooth', 'consent' => '1'], $over));
    }

    public function test_an_enquiry_is_saved_for_the_front_desk_and_nothing_else_happens(): void
    {
        $this->send(['preferred_date' => today()->addDay()->toDateString(), 'time_slot' => 'Evening (05:00 PM - 09:00 PM)'])->assertOk()->assertJson(['success' => true])->assertJsonStructure(['message', 'whatsapp_url']);

        $e = Enquiry::firstOrFail();
        $this->assertSame('Anbu Selvan', $e->name);
        $this->assertSame('9876543210', $e->phone);
        $this->assertSame('website', $e->source);
        $this->assertSame('new', $e->status->value);
        $this->assertSame($this->main->id, $e->branch_id);
        $this->assertSame('Dental implants', $e->treatment);
        $this->assertSame(today()->addDay()->toDateString(), $e->preferred_date->toDateString());
        $this->assertNotNull($e->ip);
        $this->assertSame(0, Patient::count());                                  // not a patient yet
        $this->assertSame(0, Appointment::count());                  // and no doctor's slot is taken
    }

    public function test_the_plain_form_works_without_javascript(): void
    {
        $this->post('/enquiry', ['name' => 'No Script', 'phone' => '9811100004', 'branch_id' => $this->main->id, 'consent' => '1'])->assertRedirect()->assertSessionHas('enquiry_sent');
        $this->assertSame(1, Enquiry::count());
        $this->followingRedirects()->post('/enquiry', ['name' => 'Again Person', 'phone' => '9811100005', 'consent' => '1'])->assertSee('Request received');
    }

    public function test_pressing_send_twice_is_one_enquiry(): void
    {
        $this->send()->assertOk();
        $this->send(['name' => '  anbu SELVAN '])->assertOk();

        $this->assertSame(1, Enquiry::count());
    }

    public function test_enquiry_validation_and_robots(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->send(['phone' => '12345'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->send(['name' => 'A'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->send(['preferred_date' => today()->subDay()->toDateString()])->assertStatus(422)->assertJsonValidationErrors('preferred_date');
        $this->send(['preferred_date' => '18-10-2026'])->assertStatus(422)->assertJsonValidationErrors('preferred_date');
        $this->send(['time_slot' => 'Midnight'])->assertStatus(422)->assertJsonValidationErrors('time_slot');
        $this->assertSame(0, Enquiry::count());

        $this->send(['company' => 'Buy cheap pills'])->assertOk()->assertJson(['success' => true]);   // a robot is thanked and ignored
        $this->assertSame(0, Enquiry::count());
    }

    public function test_an_unknown_or_closed_branch_falls_back_to_the_first_open_one(): void
    {
        $this->main->update(['is_active' => false]);
        $this->send(['branch_id' => $this->main->id])->assertOk();
        $this->send(['branch_id' => 9999, 'name' => 'Other Person', 'phone' => '9811100003'])->assertOk();

        $this->assertSame([$this->second->id, $this->second->id], Enquiry::orderBy('id')->pluck('branch_id')->all());
    }

    public function test_no_open_branch_gives_a_kind_message(): void
    {
        Branch::query()->update(['is_active' => false]);

        $this->send()->assertStatus(422)->assertJson(['success' => false]);
        $this->assertSame(0, Enquiry::count());
    }

    public function test_too_many_enquiries_from_one_visitor_are_slowed_down(): void
    {
        foreach (range(1, 5) as $i) {
            $this->send(['name' => "Person {$i}", 'phone' => '98111000'.sprintf('%02d', $i)])->assertOk();
        }
        $this->send(['name' => 'Person 6', 'phone' => '9811100099'])->assertStatus(429);
        $this->assertSame(5, Enquiry::count());
    }

    // ═══ several clinics ═══

    public function test_each_clinics_address_shows_only_its_own_site_and_takes_its_own_enquiries(): void
    {
        config(['clinic.base_domain' => 'example.test']);
        $other = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true, 'subdomain' => 'beta']);
        $betaBranch = new Branch(['name' => 'Beta Main Branch', 'code' => 'BETA', 'address' => '1 Beta Street', 'is_active' => true]);
        $betaBranch->organization_id = $other->id;
        $betaBranch->save();
        $betaDoctor = new Doctor(['name' => 'Dr. Beta Only', 'is_active' => true, 'show_on_website' => true]);
        $betaDoctor->organization_id = $other->id;
        $betaDoctor->save();
        $this->doctor(['name' => 'Dr. Priya Raman']);
        Setting::setMany(['hospital_name' => 'Beta Clinic'], $other->id);
        $treatment = new WebsiteTreatment(['slug' => 'beta-special', 'title' => 'Beta special', 'icon' => 'bi-stars', 'summary' => 'Only at Beta.', 'is_active' => true]);
        $treatment->organization_id = $other->id;
        $treatment->save();

        $this->get('http://beta.example.test/')->assertOk()->assertSee('Beta Main Branch')->assertSee('Beta special')->assertDontSee('Kundrathur Main Branch')->assertDontSee('Dr. Priya Raman');
        $this->get('http://beta.example.test/team')->assertSee('Dr. Beta Only')->assertDontSee('Dr. Priya Raman');
        $this->get('http://example.test/')->assertOk()->assertSee('Coming soon')->assertDontSee('Kundrathur Main Branch')->assertDontSee('Beta Main Branch');   // no clinic named: never "the first clinic"
        $this->get('/')->assertOk()->assertSee('Kundrathur Main Branch')->assertDontSee('Beta Main Branch')->assertDontSee('Beta special');   // the first clinic, by its own name in the path
        $this->get('http://example.test/treatments/beta-special')->assertNotFound();

        $this->postJson('http://beta.example.test/enquiry', ['name' => 'Beta Person', 'phone' => '9811100055', 'branch_id' => $this->main->id, 'consent' => '1'])->assertOk();   // another clinic's branch: ignored
        $e = Enquiry::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($other->id, $e->organization_id);
        $this->assertSame($betaBranch->id, $e->branch_id);
    }

    public function test_a_clinic_with_no_uploads_never_shows_another_clinics_pictures(): void
    {
        $other = Organization::create(['name' => 'Beta Clinic', 'max_branches' => 2, 'is_active' => true, 'subdomain' => 'beta']);
        $photo = new WebsitePhoto(['path' => 'website/beta.webp', 'caption' => 'Beta only', 'category' => 'clinic', 'is_active' => true]);
        $photo->organization_id = $other->id;
        $photo->save();

        $this->get('/gallery')->assertNotFound();
        $this->get('/')->assertDontSee('Beta only');
    }
}
