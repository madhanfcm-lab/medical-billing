<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\WebsiteTreatment;
use App\Services\WebsiteContent;
use App\Support\CurrentBranch;
use App\Support\SiteImages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Website → Treatments: the treatment pages. */
class TreatmentController extends Controller
{
    public const ICONS = ['bi-search-heart' => 'Check-up', 'bi-heart-pulse' => 'Pain / heart-beat', 'bi-shield-plus' => 'Implant / protection', 'bi-emoji-smile' => 'Smile', 'bi-stars' => 'Whitening', 'bi-balloon-heart' => 'Children',
        'bi-tools' => 'Tools', 'bi-activity' => 'Activity', 'bi-bandaid' => 'Care', 'bi-capsule' => 'Medicine', 'bi-lightning-charge' => 'Laser', 'bi-gem' => 'Cosmetic', 'bi-person-hearts' => 'Family', 'bi-droplet-half' => 'Hygiene',
        'bi-thermometer-half' => 'Fever / illness', 'bi-eye' => 'Eye', 'bi-eyeglasses' => 'Spectacles', 'bi-binoculars' => 'Examination', 'bi-ear' => 'Ear', 'bi-wind' => 'Nose / breathing', 'bi-mic' => 'Voice / throat',
        'bi-person-standing' => 'Back / posture', 'bi-graph-up-arrow' => 'Growth / progress', 'bi-shield-check' => 'Prevention', 'bi-calendar2-heart' => 'Women\'s health', 'bi-clipboard2-pulse' => 'Check-up', 'bi-emoji-neutral' => 'Skin', 'bi-scissors' => 'Hair', 'bi-bicycle' => 'Sports'];

    public function index(): View
    {
        return view('website-admin.treatments.index', ['treatments' => WebsiteTreatment::query()->ordered()->get(), 'starters' => count($this->site()->starterTreatments())]);
    }

    public function create(): View
    {
        return view('website-admin.treatments.form', ['treatment' => new WebsiteTreatment(['is_active' => true, 'icon' => 'bi-heart-pulse', 'sort_order' => (int) WebsiteTreatment::max('sort_order') + 1]), 'icons' => self::ICONS]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->data($request);
        $treatment = new WebsiteTreatment($data);
        $treatment->save();

        return redirect()->route('website.treatments.index')->with('success', "“{$treatment->title}” added to the website.");
    }

    public function edit(WebsiteTreatment $treatment): View
    {
        return view('website-admin.treatments.form', ['treatment' => $treatment, 'icons' => self::ICONS]);
    }

    public function update(Request $request, WebsiteTreatment $treatment): RedirectResponse
    {
        $treatment->update($this->data($request, $treatment));

        return redirect()->route('website.treatments.index')->with('success', "“{$treatment->title}” updated.");
    }

    public function destroy(WebsiteTreatment $treatment): RedirectResponse
    {
        SiteImages::delete($treatment->image_path);
        $treatment->delete();

        return redirect()->route('website.treatments.index')->with('success', __('Treatment removed from the website.'));
    }

    /** The starter wording of the signed-in clinic's specialty (WebsiteContent for the clinic being managed, not the public address). */
    private function site(): WebsiteContent
    {
        return new WebsiteContent(app(CurrentBranch::class)->organizationWriteId());
    }

    /** Copy the starter treatments in so they can be edited (only when there are none yet). */
    public function loadStarters(): RedirectResponse
    {
        if (WebsiteTreatment::query()->exists()) {
            return back()->with('error', __('You already have treatment pages.'));
        }

        foreach ($this->site()->starterTreatments() as $i => $t) {
            WebsiteTreatment::create([
                'slug' => Str::slug($t['title']), 'title' => $t['title'], 'icon' => $t['icon'], 'tag' => $t['tag'] ?? null, 'category' => $t['category'] ?? null, 'summary' => $t['text'],
                'body' => $t['body'] ?? null, 'benefits' => $t['benefits'] ?? [], 'sort_order' => $i + 1, 'is_active' => true,
            ]);
        }

        return redirect()->route('website.treatments.index')->with('success', __('Starter treatments added. Edit them to match your clinic, and add a photo to each.'));
    }

    /** @return array<string, mixed> */
    private function data(Request $request, ?WebsiteTreatment $treatment = null): array
    {
        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('title')))]);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:80', org_unique('website_treatments', 'slug')->ignore($treatment?->id)],
            'icon' => ['required', 'string', 'in:'.implode(',', array_keys(self::ICONS))],
            'tag' => ['nullable', 'string', 'max:40'],
            'category' => ['nullable', 'in:'.implode(',', WebsiteTreatment::CATEGORIES)],
            'summary' => ['required', 'string', 'max:300'],
            'body' => ['nullable', 'string', 'max:6000'],
            'benefits_text' => ['nullable', 'string', 'max:1500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:170'],
            'is_active' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'remove_image' => ['nullable', 'boolean'],
        ], [
            'title.required' => 'Give the treatment a name.',
            'summary.required' => 'Write one or two sentences about it.',
            'slug.unique' => 'Another treatment page already has this web address.',
        ]);

        $out = [
            'title' => $data['title'], 'slug' => $data['slug'], 'icon' => $data['icon'], 'tag' => $data['tag'] ?? null, 'category' => $data['category'] ?? null, 'summary' => $data['summary'], 'body' => $data['body'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 0), 'seo_title' => $data['seo_title'] ?? null, 'seo_description' => $data['seo_description'] ?? null, 'is_active' => $request->boolean('is_active'),
            'benefits' => collect(preg_split('/\R/', (string) ($data['benefits_text'] ?? '')))->map(fn ($l) => trim($l))->filter()->values()->all(),
        ];

        if ($request->hasFile('image')) {
            SiteImages::delete($treatment?->image_path);
            $out['image_path'] = SiteImages::store($request->file('image'), 1400);
        } elseif ($request->boolean('remove_image') && $treatment) {
            SiteImages::delete($treatment->image_path);
            $out['image_path'] = null;
        }

        return $out;
    }
}
