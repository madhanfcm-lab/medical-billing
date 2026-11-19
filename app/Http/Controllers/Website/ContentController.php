<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\GooglePlaces;
use App\Support\SiteImages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Website → Content: the words, links and picture at the top of the public website. */
class ContentController extends Controller
{
    private const KEYS = ['site_name', 'site_tagline', 'site_intro', 'site_about', 'site_whatsapp', 'site_public_phone', 'site_public_email', 'site_review_url',
        'site_rating_value', 'site_rating_count', 'site_instagram', 'site_facebook', 'site_youtube', 'site_established', 'site_location',
        'site_technology', 'site_payment_info', 'site_patients_treated', 'site_insurance', 'site_seo_title', 'site_seo_description', 'site_google_place_id', 'site_google_verification', 'site_ga4_id'];

    public function edit(): View
    {
        $values = [];
        foreach (self::KEYS as $key) {
            $values[$key] = Setting::get($key);
        }

        return view('website-admin.content', ['google' => GooglePlaces::cached(), 'googleReady' => app(GooglePlaces::class)->configured(), 'values' => $values, 'aboutUrl' => SiteImages::url(Setting::get('site_about_image')), 'heroUrl' => SiteImages::url(Setting::get('site_hero_image')), 'defaults' => config('website.defaults')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'site_name' => ['nullable', 'string', 'max:150'],
            'site_tagline' => ['nullable', 'string', 'max:120'],
            'site_intro' => ['nullable', 'string', 'max:300'],
            'site_about' => ['nullable', 'string', 'max:3000'],
            'site_whatsapp' => ['nullable', 'regex:/^\+?\d[\d\s]{8,17}$/'],
            'site_public_phone' => ['nullable', 'string', 'max:20'],
            'site_public_email' => ['nullable', 'email', 'max:150'],
            'site_review_url' => ['nullable', 'url:http,https', 'max:500'],
            'site_rating_value' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'site_rating_count' => ['nullable', 'integer', 'min:1', 'max:1000000', 'required_with:site_rating_value'],
            'site_instagram' => ['nullable', 'url:http,https', 'max:300'],
            'site_facebook' => ['nullable', 'url:http,https', 'max:300'],
            'site_youtube' => ['nullable', 'url:http,https', 'max:300'],
            'site_established' => ['nullable', 'integer', 'min:1950', 'max:'.now()->year],
            'site_location' => ['nullable', 'string', 'max:80'],
            'site_technology' => ['nullable', 'string', 'max:3000'],
            'site_patients_treated' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'site_insurance' => ['nullable', 'boolean'],
            'site_payment_info' => ['nullable', 'string', 'max:1500'],
            'site_seo_title' => ['nullable', 'string', 'max:70'],
            'site_seo_description' => ['nullable', 'string', 'max:170'],
            'site_google_place_id' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_-]+$/'],
            'site_google_verification' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
            'site_ga4_id' => ['nullable', 'string', 'regex:/^G-[A-Z0-9]{6,14}$/'],
            'hero_image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'remove_hero_image' => ['nullable', 'boolean'],
            'about_image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'remove_about_image' => ['nullable', 'boolean'],
        ], [
            'site_whatsapp.regex' => 'Enter the WhatsApp number with digits only, e.g. 919597815229.',
            'site_review_url.url' => 'Paste the full link (it starts with https://).',
            'site_rating_count.required_with' => 'Enter how many reviews that rating is from.',
            'site_rating_value.max' => 'A rating is out of 5.',
            'site_google_place_id.regex' => 'A Place ID has only letters, numbers, dashes and underscores (it often starts with ChIJ).',
            'site_ga4_id.regex' => 'A Google Analytics ID looks like G-ABC123XYZ.',
            'site_google_verification.regex' => 'Paste only the code from the verification tag, not the whole tag.',
            'hero_image.max' => 'The picture may not be larger than 8 MB.',
            'about_image.max' => 'The picture may not be larger than 8 MB.',
        ]);

        $values = collect($data)->only(self::KEYS)->map(fn ($v) => filled($v) ? (string) $v : null)->all();
        $values['site_whatsapp'] = filled($values['site_whatsapp'] ?? null) ? preg_replace('/\D+/', '', $values['site_whatsapp']) : null;

        // The two pictures on the website's front: the home page photo and the About photo.
        $oldImages = [];
        $newImages = [];
        try {
            foreach (['hero' => 'site_hero_image', 'about' => 'site_about_image'] as $field => $key) {
                if ($request->hasFile($field.'_image')) {
                    $oldImages[] = Setting::get($key);
                    $newImages[] = $values[$key] = SiteImages::store($request->file($field.'_image'), 1800, $field.'_image');
                } elseif ($request->boolean('remove_'.$field.'_image')) {
                    $oldImages[] = Setting::get($key);
                    $values[$key] = null;
                }
            }
        } catch (\Throwable $e) {
            array_map([SiteImages::class, 'delete'], $newImages);
            throw $e;
        }

        Setting::setMany($values);
        array_map([SiteImages::class, 'delete'], $oldImages);   // the old pictures go only once the new ones are saved

        return back()->with('success', __('Website content saved.'));
    }

    /** Read the clinic's rating and reviews from Google now (it also happens each night). */
    public function syncGoogle(GooglePlaces $google): RedirectResponse
    {
        try {
            $data = $google->sync();
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $data['rating'] ? "Read from Google: {$data['rating']} stars from {$data['count']} reviews." : 'Google answered, but has no rating for that listing yet.');
    }
}
