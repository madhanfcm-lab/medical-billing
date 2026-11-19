<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\WebsiteArticle;
use App\Models\WebsiteTreatment;
use App\Services\WebsiteContent;
use Illuminate\View\View;

/** Website → SEO check: what is helping the clinic show up on Google, and what is still missing. */
class SeoController extends Controller
{
    public function index(): View
    {
        $site = WebsiteContent::forCurrentClinic();
        $cards = collect($site->branchCards());
        $treatments = $site->treatments();
        $own = WebsiteTreatment::query()->exists();

        $check = fn (string $group, string $label, bool $ok, string $fix, ?string $url = null, bool $important = false) => compact('group', 'label', 'ok', 'fix', 'url', 'important');
        $checks = [
            $check('Basics', 'Your town is set', filled($site->setting('site_location')), 'Say where you are (Website → Content). People search for “a doctor in your town”.', route('website.content'), true),
            $check('Basics', 'Home page title and description written', filled($site->setting('site_seo_title')) && filled($site->setting('site_seo_description')), 'Write them under “Search engines” on Website → Content.', route('website.content'), true),
            $check('Basics', 'Your own home page photo', $site->heroImage() !== null, 'Upload a real photo of the clinic or team (Website → Content). It is the first thing visitors see.', route('website.content')),
            $check('Basics', 'Search Console connected', filled($site->setting('site_google_verification')), 'Verify the site in Google Search Console and paste the code, then submit '.url('/sitemap.xml').'.', route('website.content'), true),
            $check('Google listing', 'Google Place ID or typed rating set', filled($site->setting('site_google_place_id')) || $site->rating() !== null, 'Add your Place ID so the real rating and reviews appear on the site.', route('website.content')),
            $check('Treatments', 'Treatment pages written by you', $own, 'The standard wording is shared by many clinics. Add your own text and photos.', route('website.treatments.index'), true),
            $check('Treatments', 'Every treatment has a photo', $own && $treatments->every(fn ($t) => filled($t->image)), 'Add a photo to each treatment page.', route('website.treatments.index')),
            $check('Articles', 'At least three articles published', WebsiteArticle::query()->live()->count() >= 3, 'Articles that answer patients\' questions bring in people searching Google.', route('website.articles.index')),
            $check('Team', 'Doctors shown with a photo', $site->doctors()->isNotEmpty() && $site->doctors()->every(fn ($d) => filled($d->photo ?? $d->photo_path ?? null)), 'Doctors with names, qualifications and photos build trust.', route('doctors.index')),
        ];
        foreach ($cards as $c) {
            $b = $c['name'];
            $checks[] = $check("Branch: {$b}", 'Phone, address and opening hours', filled($c['phone']) && filled($c['address']) && ! empty($c['hours']), 'These appear in Google search results for the branch.', route('branches.edit', $c['id']), true);
            $checks[] = $check("Branch: {$b}", 'Map position (latitude and longitude)', filled($c['lat']) && filled($c['lng']), 'Lets Google place the clinic exactly on the map.', route('branches.edit', $c['id']));
            $checks[] = $check("Branch: {$b}", 'Description and areas served written', filled($c['about']) && filled($c['areas']), 'Explains the branch and the neighbourhoods it serves.', route('branches.edit', $c['id']));
            $checks[] = $check("Branch: {$b}", 'Its own photo', filled($c['photo']), 'A real photo of the front of the branch.', route('branches.edit', $c['id']));
        }
        $done = collect($checks)->where('ok', true)->count();

        return view('website-admin.seo', ['checks' => collect($checks)->groupBy('group'), 'score' => (int) round($done / max(1, count($checks)) * 100), 'sitemap' => url('/sitemap.xml')]);
    }
}
