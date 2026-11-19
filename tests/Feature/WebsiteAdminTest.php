<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Models\WebsitePhoto;
use App\Models\WebsiteTreatment;
use App\Support\SiteImages;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsesClinicAddress;
use Tests\TestCase;

/** The admin side of the website: content, treatments, gallery, and the website fields on doctors and branches. */
class WebsiteAdminTest extends TestCase
{
    use UsesClinicAddress;
    use RefreshDatabase;

    private User $admin;

    private User $rita;

    protected function setUp(): void
    {
        parent::setUp();
        Organization::query()->update(['primary_specialty' => 'dental', 'specialty_state' => 'confirmed']);   // these tests describe a dental clinic's starter site
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('public');
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->rita = User::factory()->create()->assignRole('receptionist');
    }

    private function photo(string $name = 'p.jpg', int $w = 2400, int $h = 1600): UploadedFile
    {
        return UploadedFile::fake()->image($name, $w, $h);
    }

    // ═══ who may ═══

    public function test_only_the_admin_manages_the_website(): void
    {
        foreach (['/website', '/website/treatments', '/website/treatments/create', '/website/gallery'] as $url) {
            $this->actingAs($this->rita)->get($url)->assertForbidden();
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
        $this->actingAs($this->admin)->get('/dashboard')->assertSee('Website');
        $this->actingAs($this->rita)->put('/website', ['site_tagline' => 'Hacked'])->assertForbidden();
        $this->assertNull(Setting::get('site_tagline'));
    }

    // ═══ pictures ═══

    public function test_uploads_are_resized_and_saved_as_webp_and_old_ones_are_removed(): void
    {
        $path = SiteImages::store($this->photo('big.jpg', 4000, 3000), 1800);

        $this->assertStringStartsWith('website/', $path);
        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame(1800, $w);
        $this->assertSame(1350, $h);                                   // shrunk, proportions kept
        $this->assertStringContainsString('/site-media/'.basename($path), SiteImages::url($path));

        $small = SiteImages::store($this->photo('small.png', 400, 300), 1800);
        [$w] = getimagesizefromstring(Storage::disk('public')->get($small));
        $this->assertSame(400, $w);                                    // never enlarged

        SiteImages::delete($path);
        Storage::disk('public')->assertMissing($path);
        SiteImages::delete('logos/not-ours.png');                      // only the website's own folder is ever touched
        $this->assertNull(SiteImages::url('logos/not-ours.png'));
    }

    // ═══ content ═══

    public function test_the_admin_edits_the_home_page_content(): void
    {
        $this->actingAs($this->admin)->get('/website')->assertOk()->assertSee('The top of the home page')->assertSee('Google rating and reviews');

        $this->put('/website', [
            'site_tagline' => 'Smiles done right', 'site_intro' => 'Our own intro', 'site_about' => "Para one.\n\nPara two.", 'site_location' => 'Kundrathur, Chennai',
            'site_whatsapp' => '+91 98765 00000', 'site_public_phone' => '+91 98765 00001', 'site_public_email' => 'hello@clinic.test', 'site_review_url' => 'https://g.page/r/abc/review',
            'site_rating_value' => '4.8', 'site_rating_count' => '120', 'site_instagram' => 'https://instagram.com/harya', 'site_established' => '2022',
            'hero_image' => $this->photo('hero.jpg'),
        ])->assertSessionHasNoErrors();

        $this->assertSame('Smiles done right', Setting::get('site_tagline'));
        $this->assertSame('919876500000', Setting::get('site_whatsapp'));                // digits only
        $this->assertSame('4.8', Setting::get('site_rating_value'));
        $this->assertNotNull(Setting::get('site_hero_image'));
        Storage::disk('public')->assertExists(Setting::get('site_hero_image'));
        $this->get('/')->assertSee('Smiles done right')->assertSee('Our own intro');
    }

    public function test_blank_fields_clear_a_setting_and_a_new_picture_replaces_the_old_one(): void
    {
        $this->actingAs($this->admin)->put('/website', ['site_tagline' => 'First', 'hero_image' => $this->photo('a.jpg')]);
        $old = Setting::get('site_hero_image');

        $this->put('/website', ['site_tagline' => '', 'hero_image' => $this->photo('b.jpg')])->assertSessionHasNoErrors();
        $this->assertNull(Setting::get('site_tagline'));
        Storage::disk('public')->assertMissing($old);
        $new = Setting::get('site_hero_image');
        Storage::disk('public')->assertExists($new);

        $this->put('/website', ['remove_hero_image' => 1])->assertSessionHasNoErrors();
        $this->assertNull(Setting::get('site_hero_image'));
        Storage::disk('public')->assertMissing($new);
    }

    public function test_content_is_validated(): void
    {
        $this->actingAs($this->admin);
        $this->put('/website', ['site_whatsapp' => 'abc'])->assertSessionHasErrors('site_whatsapp');
        $this->put('/website', ['site_review_url' => 'not a link'])->assertSessionHasErrors('site_review_url');
        $this->put('/website', ['site_rating_value' => '6', 'site_rating_count' => '5'])->assertSessionHasErrors('site_rating_value');
        $this->put('/website', ['site_rating_value' => '4.5'])->assertSessionHasErrors('site_rating_count');       // a rating needs the number of reviews behind it
        $this->put('/website', ['site_established' => '1800'])->assertSessionHasErrors('site_established');
        $this->put('/website', ['hero_image' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('hero_image');
        $this->put('/website', ['site_public_email' => 'nope'])->assertSessionHasErrors('site_public_email');
    }

    // ═══ treatments ═══

    public function test_the_starter_treatments_can_be_copied_in_once(): void
    {
        $this->actingAs($this->admin)->get('/website/treatments')->assertSee('No treatment pages of your own yet')->assertSee('standard treatments');

        $this->post('/website/treatments/load-starters')->assertRedirect(route('website.treatments.index'));
        $this->assertSame(count(config('specialty_presets.dental.website.treatments')), WebsiteTreatment::count());
        $first = WebsiteTreatment::orderBy('sort_order')->first();
        $this->assertSame('check-ups-cleaning', $first->slug);
        $this->assertNotEmpty($first->benefits);

        $this->post('/website/treatments/load-starters')->assertSessionHas('error');
        $this->assertSame(count(config('specialty_presets.dental.website.treatments')), WebsiteTreatment::count());
    }

    public function test_treatments_are_added_edited_and_removed(): void
    {
        $this->actingAs($this->admin)->post('/website/treatments', [
            'title' => 'Laser gum care', 'summary' => 'Gentle gum treatment.', 'body' => 'Body text.', 'benefits_text' => "Less bleeding\n\nQuick healing", 'icon' => 'bi-stars',
            'tag' => 'New', 'sort_order' => 3, 'is_active' => 1, 'image' => $this->photo('t.jpg'),
        ])->assertSessionHasNoErrors();

        $t = WebsiteTreatment::firstOrFail();
        $this->assertSame('laser-gum-care', $t->slug);
        $this->assertSame(['Less bleeding', 'Quick healing'], $t->benefits);
        Storage::disk('public')->assertExists($t->image_path);
        $oldImage = $t->image_path;

        $this->get("/website/treatments/{$t->id}/edit")->assertOk()->assertSee('Laser gum care');
        $this->put("/website/treatments/{$t->id}", ['title' => 'Laser gum therapy', 'slug' => 'laser-gum-care', 'summary' => 'Updated.', 'icon' => 'bi-stars', 'is_active' => 0, 'image' => $this->photo('t2.jpg')])->assertSessionHasNoErrors();
        $t->refresh();
        $this->assertSame('Laser gum therapy', $t->title);
        $this->assertFalse($t->is_active);
        Storage::disk('public')->assertMissing($oldImage);
        $this->get('/treatments/laser-gum-care')->assertNotFound();                      // switched off

        $this->delete("/website/treatments/{$t->id}")->assertRedirect();
        $this->assertSame(0, WebsiteTreatment::count());
        Storage::disk('public')->assertMissing($t->image_path);
    }

    public function test_treatment_rules(): void
    {
        $this->actingAs($this->admin);
        $base = ['title' => 'Whitening', 'summary' => 'Brighter.', 'icon' => 'bi-stars'];

        $this->post('/website/treatments', $base)->assertSessionHasNoErrors();
        $this->post('/website/treatments', $base)->assertSessionHasErrors('slug');                         // same address twice
        $this->post('/website/treatments', ['title' => '', 'summary' => '', 'icon' => 'bi-stars'])->assertSessionHasErrors(['title', 'summary']);
        $this->post('/website/treatments', ['title' => 'Other', 'summary' => 'x', 'icon' => 'bi-not-allowed'])->assertSessionHasErrors('icon');
        $this->post('/website/treatments', ['title' => 'Typed', 'slug' => 'My Own Address!!', 'summary' => 'x', 'icon' => 'bi-stars']);
        $this->assertSame('my-own-address', WebsiteTreatment::where('title', 'Typed')->value('slug'));
    }

    public function test_the_same_address_is_fine_in_two_clinics(): void
    {
        $other = Organization::create(['name' => 'Beta', 'max_branches' => 1, 'is_active' => true]);
        $theirs = new WebsiteTreatment(['slug' => 'whitening', 'title' => 'Theirs', 'icon' => 'bi-stars', 'summary' => 'x', 'is_active' => true]);
        $theirs->organization_id = $other->id;
        $theirs->save();

        $this->actingAs($this->admin)->post('/website/treatments', ['title' => 'Whitening', 'summary' => 'Ours.', 'icon' => 'bi-stars'])->assertSessionHasNoErrors();
        $this->assertSame(2, WebsiteTreatment::withoutGlobalScopes()->where('slug', 'whitening')->count());
        $this->get("/website/treatments/{$theirs->id}/edit")->assertNotFound();                           // never reachable from another clinic
    }

    // ═══ gallery ═══

    public function test_photos_are_uploaded_captioned_hidden_and_deleted(): void
    {
        $this->actingAs($this->admin)->post('/website/gallery', ['photos' => [$this->photo('one.jpg'), $this->photo('two.png', 800, 600)], 'category' => 'clinic'])->assertSessionHasNoErrors();

        $this->assertSame(2, WebsitePhoto::count());
        $photo = WebsitePhoto::orderBy('id')->first();
        Storage::disk('public')->assertExists($photo->path);
        $this->get('/website/gallery')->assertOk()->assertSee('/site-media/'.basename($photo->path), false);

        $this->put("/website/gallery/{$photo->id}", ['caption' => 'Reception desk', 'category' => 'team', 'sort_order' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Reception desk', $photo->fresh()->caption);
        $this->get('/gallery')->assertOk()->assertSee('Reception desk');

        $this->put("/website/gallery/{$photo->id}", ['category' => 'team', 'is_active' => 0]);
        $this->assertFalse($photo->fresh()->is_active);

        $this->delete("/website/gallery/{$photo->id}")->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($photo->path);
        $this->assertSame(1, WebsitePhoto::count());
    }

    public function test_gallery_uploads_are_checked(): void
    {
        $this->actingAs($this->admin);
        $this->post('/website/gallery', ['category' => 'clinic'])->assertSessionHasErrors('photos');
        $this->post('/website/gallery', ['photos' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], 'category' => 'clinic'])->assertSessionHasErrors('photos.0');
        $this->post('/website/gallery', ['photos' => [$this->photo()], 'category' => 'selfies'])->assertSessionHasErrors('category');
        $this->assertSame(0, WebsitePhoto::count());
    }

    // ═══ doctors and branches ═══

    public function test_a_doctors_website_profile_is_saved_with_a_photo(): void
    {
        $dept = Department::factory()->create();
        $this->actingAs($this->admin)->get('/doctors/create')->assertOk()->assertSee('On the website')->assertSee('Show this doctor on the website');

        $this->post('/doctors', [
            'name' => 'Dr. Meena', 'specialization' => 'Dental Surgeon', 'department_id' => $dept->id, 'consultation_fee' => 300, 'is_active' => 1,
            'show_on_website' => 1, 'qualifications' => 'BDS', 'experience_years' => 6, 'bio' => 'Cares about comfort.', 'website_order' => 1, 'photo' => $this->photo('surya.jpg', 1500, 1500),
        ])->assertSessionHasNoErrors();

        $d = Doctor::where('name', 'Dr. Meena')->firstOrFail();
        $this->assertTrue($d->show_on_website);
        $this->assertSame('BDS', $d->qualifications);
        $this->assertSame(6, $d->experience_years);
        Storage::disk('public')->assertExists($d->photo_path);
        $this->get('/team')->assertSee('Dr. Meena')->assertSee('BDS')->assertSee('6 years of experience')->assertSee('Cares about comfort.');

        $old = $d->photo_path;
        $this->put("/doctors/{$d->id}", ['name' => 'Dr. Meena', 'consultation_fee' => 300, 'is_active' => 1, 'show_on_website' => 1, 'photo' => $this->photo('new.jpg', 900, 900)])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($old);
        $this->put("/doctors/{$d->id}", ['name' => 'Dr. Meena', 'consultation_fee' => 300, 'is_active' => 1, 'show_on_website' => 0, 'remove_photo' => 1])->assertSessionHasNoErrors();
        $this->assertNull($d->fresh()->photo_path);
        $this->assertFalse($d->fresh()->show_on_website);
        $this->get('/team')->assertDontSee('Dr. Meena');
    }

    public function test_doctor_website_fields_are_validated(): void
    {
        $this->actingAs($this->admin);
        $base = ['name' => 'Dr. X', 'consultation_fee' => 0, 'is_active' => 1];

        $this->post('/doctors', $base + ['experience_years' => 99])->assertSessionHasErrors('experience_years');
        $this->post('/doctors', $base + ['bio' => str_repeat('a', 1501)])->assertSessionHasErrors('bio');
        $this->post('/doctors', $base + ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
        $this->post('/doctors', $base)->assertSessionHasNoErrors();                                      // all the website fields are optional
        $this->assertFalse(Doctor::where('name', 'Dr. X')->first()->show_on_website);
    }

    public function test_a_branchs_website_details_are_saved_as_lists(): void
    {
        $this->actingAs($this->admin)->get('/branches/create')->assertOk()->assertSee('On the website')->assertSee('Google Maps link');

        $this->post('/branches', [
            'name' => 'North Branch', 'code' => 'nor', 'address' => '9 North Road', 'phone' => '+91 90000 00009', 'is_active' => 1, 'show_on_website' => 1,
            'landmark' => 'Opposite the petrol bunk', 'whatsapp' => '+91 90000 00009', 'maps_url' => 'https://maps.app.goo.gl/abc',
            'hours_text' => "Monday – Saturday | 9:30 AM – 9:00 PM\nSunday | 10:00 AM – 2:00 PM\n\nBy appointment on holidays",
            'facilities_text' => "Digital X-ray\n  Children's chamber  \n", 'photo' => $this->photo('front.jpg'),
        ])->assertSessionHasNoErrors();

        $b = Branch::where('code', 'NOR')->firstOrFail();
        $this->assertSame([['days' => 'Monday – Saturday', 'time' => '9:30 AM – 9:00 PM'], ['days' => 'Sunday', 'time' => '10:00 AM – 2:00 PM'], ['days' => 'By appointment on holidays', 'time' => '']], $b->hours);
        $this->assertSame(['Digital X-ray', "Children's chamber"], $b->facilities);
        $this->assertSame('919000000009', $b->whatsapp);
        $this->assertSame('https://maps.app.goo.gl/abc', $b->maps_url);
        Storage::disk('public')->assertExists($b->photo_path);

        $this->get("/branches/{$b->id}/edit")->assertOk()->assertSee('Monday – Saturday | 9:30 AM – 9:00 PM')->assertSee('Digital X-ray');
        $this->get('/contact')->assertSee('North Branch')->assertSee('Opposite the petrol bunk')->assertSee('https://maps.app.goo.gl/abc', false)->assertSee('wa.me/919000000009', false)->assertSee('/site-media/'.basename($b->photo_path), false);

        // changing a list again, and clearing one
        $this->put("/branches/{$b->id}", ['name' => 'North Branch', 'code' => 'NOR', 'is_active' => 1, 'show_on_website' => 0, 'hours_text' => '', 'facilities_text' => 'Only one', 'remove_photo' => 1])->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertNull($b->hours);
        $this->assertSame(['Only one'], $b->facilities);
        $this->assertNull($b->photo_path);
        $this->get('/contact')->assertDontSee('North Branch');
    }

    public function test_branch_website_fields_are_validated(): void
    {
        $this->actingAs($this->admin);
        $base = ['name' => 'Check Branch', 'code' => 'CHK', 'is_active' => 1];

        $this->post('/branches', $base + ['maps_url' => 'not a link'])->assertSessionHasErrors('maps_url');
        $this->post('/branches', $base + ['whatsapp' => 'call me'])->assertSessionHasErrors('whatsapp');
        $this->post('/branches', $base + ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
        $this->assertSame(0, Branch::where('code', 'CHK')->count());
    }
}
