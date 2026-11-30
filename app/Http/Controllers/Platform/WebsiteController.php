<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Marketing\Site;
use App\Models\MarketingFaq;
use App\Models\MarketingMedia;
use App\Models\MarketingPlan;
use App\Models\MarketingProduct;
use App\Models\PlatformActivity;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The platform owner's editor for the company website: branding, contact details, products, pricing, FAQ and legal text. */
class WebsiteController extends Controller
{
    private const SETTING_KEYS = [
        'brand.name', 'brand.tagline', 'brand.color', 'brand.accent', 'brand.glyph',
        'contact.email', 'contact.phone', 'contact.whatsapp', 'contact.address', 'contact.hours', 'contact.notify_email',
        'company.legal_name', 'footer.text', 'brand.logo_media', 'brand.favicon_media', 'seo.allow_indexing',
        'social.linkedin', 'social.x', 'social.facebook', 'social.instagram', 'social.youtube',
    ];

    // ---- branding, contact, about, legal -------------------------------------------------------------------------

    public function settings(Request $request): View
    {
        $this->gate($request);

        return view('platform.website.settings', ['s' => Site::all(), 'glyphs' => Site::GLYPHS, 'media' => MarketingMedia::query()->latest('id')->get()]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $this->gate($request);
        $data = $request->validate([
            'brand_name' => ['required', 'string', 'max:60'],
            'brand_tagline' => ['nullable', 'string', 'max:200'],
            'brand_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'brand_accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'brand_glyph' => ['required', Rule::in(array_keys(Site::GLYPHS))],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'contact_notify_email' => ['nullable', 'email', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'contact_whatsapp' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\s\-]*$/'],
            'contact_address' => ['nullable', 'string', 'max:300'],
            'contact_hours' => ['nullable', 'string', 'max:120'],
            'company_legal_name' => ['nullable', 'string', 'max:150'],
            'footer_text' => ['nullable', 'string', 'max:400'],
            'brand_logo_media' => ['nullable', 'integer', Rule::exists('marketing_media', 'id')],
            'brand_favicon_media' => ['nullable', 'integer', Rule::exists('marketing_media', 'id')],
            'seo_allow_indexing' => ['nullable', 'in:0,1'],
            'social_linkedin' => ['nullable', 'url:https', 'max:255'],
            'social_x' => ['nullable', 'url:https', 'max:255'],
            'social_facebook' => ['nullable', 'url:https', 'max:255'],
            'social_instagram' => ['nullable', 'url:https', 'max:255'],
            'social_youtube' => ['nullable', 'url:https', 'max:255'],
        ]);

        $values = [];
        foreach (self::SETTING_KEYS as $key) {
            $values[$key] = (string) ($data[str_replace('.', '_', $key)] ?? '');
        }
        $values['seo.allow_indexing'] = ($data['seo_allow_indexing'] ?? '1') === '0' ? '0' : '1';
        $before = Site::all();
        Site::save($values);
        $this->audit('settings', 'Changed website settings: '.implode(', ', array_keys(array_filter($values, fn ($v, $k) => ($before[$k] ?? '') !== $v, ARRAY_FILTER_USE_BOTH))), null, null);

        return back()->with('success', __('Website settings saved.'));
    }

    // ---- change log -----------------------------------------------------------------------------------------------

    public function changes(Request $request): View
    {
        $this->gate($request);

        return view('platform.website.changes', ['rows' => PlatformActivity::query()->where('event', 'like', 'website.%')->with('user:id,name')->latest('id')->paginate(30)]);
    }

    // ---- FAQ ------------------------------------------------------------------------------------------------------

    public function faqs(Request $request): View
    {
        $this->gate($request);

        return view('platform.website.faqs', ['faqs' => MarketingFaq::query()->orderBy('sort')->orderBy('id')->get()]);
    }

    public function saveFaqs(Request $request): RedirectResponse
    {
        $this->gate($request);
        $request->validate([
            'rows' => ['array', 'max:100'],
            'rows.*.id' => ['nullable', 'integer'],
            'rows.*.question' => ['nullable', 'string', 'max:255'],
            'rows.*.answer' => ['nullable', 'string', 'max:3000'],
            'rows.*.published' => ['nullable'],
        ]);

        $keep = [];
        foreach (array_values((array) $request->input('rows', [])) as $i => $row) {
            if (blank($row['question'] ?? null) || blank($row['answer'] ?? null)) {
                continue;   // an empty row is dropped
            }
            $faq = ! empty($row['id']) ? MarketingFaq::query()->find($row['id']) : null;
            $faq ??= new MarketingFaq;
            $faq->fill(['question' => $row['question'], 'answer' => $row['answer'], 'sort' => $i + 1, 'published' => ! empty($row['published'])])->save();
            $keep[] = $faq->id;
        }
        MarketingFaq::query()->whereNotIn('id', $keep)->delete();
        $this->audit('faq', 'Saved the FAQ ('.count($keep).' questions)');

        return back()->with('success', __('FAQ saved.'));
    }

    // ---- pricing plans --------------------------------------------------------------------------------------------

    public function plans(Request $request): View
    {
        $this->gate($request);

        return view('platform.website.plans', ['plans' => MarketingPlan::query()->orderBy('sort')->orderBy('id')->get()]);
    }

    public function savePlans(Request $request): RedirectResponse
    {
        $this->gate($request);
        $request->validate([
            'rows' => ['array', 'max:12'],
            'rows.*.id' => ['nullable', 'integer'],
            'rows.*.name' => ['nullable', 'string', 'max:100'],
            'rows.*.price' => ['nullable', 'string', 'max:60'],
            'rows.*.period' => ['nullable', 'string', 'max:80'],
            'rows.*.branch_limit' => ['nullable', 'string', 'max:80'],
            'rows.*.user_limit' => ['nullable', 'string', 'max:80'],
            'rows.*.support' => ['nullable', 'string', 'max:120'],
            'rows.*.description' => ['nullable', 'string', 'max:255'],
            'rows.*.features' => ['nullable', 'string', 'max:3000'],
        ]);

        $keep = [];
        foreach (array_values((array) $request->input('rows', [])) as $i => $row) {
            if (blank($row['name'] ?? null) || blank($row['price'] ?? null)) {
                continue;
            }
            $plan = ! empty($row['id']) ? MarketingPlan::query()->find($row['id']) : null;
            $plan ??= new MarketingPlan(['slug' => $this->uniqueSlug(MarketingPlan::class, $row['name'])]);
            $plan->fill([
                'name' => $row['name'], 'price' => $row['price'], 'period' => $row['period'] ?? null, 'branch_limit' => $row['branch_limit'] ?? null, 'user_limit' => $row['user_limit'] ?? null, 'support' => $row['support'] ?? null,
                'description' => $row['description'] ?? null, 'features' => $this->lines($row['features'] ?? ''),
                'highlight' => (string) $request->input('highlight') === (string) $i, 'sort' => $i + 1, 'published' => ! empty($row['published']),
            ])->save();
            $keep[] = $plan->id;
        }
        MarketingPlan::query()->whereNotIn('id', $keep)->delete();
        $this->audit('pricing', 'Saved pricing plans ('.count($keep).' plans)');

        return back()->with('success', __('Pricing saved.'));
    }

    // ---- products -------------------------------------------------------------------------------------------------

    public function products(Request $request): View
    {
        $this->gate($request);

        return view('platform.website.products', ['products' => MarketingProduct::query()->orderBy('sort')->orderBy('id')->get()]);
    }

    public function createProduct(Request $request): View
    {
        $this->gate($request);

        return view('platform.website.product', ['product' => new MarketingProduct(['status' => 'upcoming', 'published' => true, 'icon' => 'hex', 'sort' => 99])]);
    }

    public function editProduct(Request $request, MarketingProduct $product): View
    {
        $this->gate($request);

        return view('platform.website.product', ['product' => $product]);
    }

    public function saveProduct(Request $request, ?MarketingProduct $product = null): RedirectResponse
    {
        $this->gate($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'status' => ['required', 'in:live,upcoming'],
            'icon' => ['required', Rule::in(array_keys(Site::GLYPHS))],
            'tagline' => ['nullable', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'audience' => ['nullable', 'string', 'max:1000'],
            'features' => ['nullable', 'string', 'max:6000'],
            'modules' => ['nullable', 'string', 'max:2000'],
            'benefits' => ['nullable', 'string', 'max:2000'],
            'workflow' => ['nullable', 'string', 'max:3000'],
            'multi_branch' => ['nullable', 'string', 'max:2000'],
            'security' => ['nullable', 'string', 'max:2000'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $product ??= new MarketingProduct(['slug' => $this->uniqueSlug(MarketingProduct::class, $data['name'])]);
        $product->fill([
            'name' => $data['name'], 'status' => $data['status'], 'icon' => $data['icon'], 'tagline' => $data['tagline'] ?? null, 'summary' => $data['summary'] ?? null,
            'audience' => $data['audience'] ?? null, 'multi_branch' => $data['multi_branch'] ?? null, 'security' => $data['security'] ?? null,
            'features' => $this->withIcons($this->pairs($data['features'] ?? ''), (array) $product->features), 'modules' => $this->lines($data['modules'] ?? ''), 'benefits' => $this->lines($data['benefits'] ?? ''),
            'workflow' => array_map(fn ($p) => ['title' => $p['title'], 'text' => $p['text']], $this->pairs($data['workflow'] ?? '')),
            'sort' => (int) ($data['sort'] ?? 99), 'published' => $request->boolean('published'),
        ])->save();

        $this->audit('product', 'Saved product '.$product->name);

        return redirect()->route('platform.website.products.edit', $product)->with('success', __('Product saved.'));
    }

    // ---- helpers --------------------------------------------------------------------------------------------------

    /** One item per line. @return list<string> */
    private function lines(?string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $text) ?: []), fn ($l) => $l !== ''));
    }

    /** "Title | text" per line. @return list<array{icon: string, title: string, text: string}> */
    private function pairs(?string $text): array
    {
        return array_map(function ($l) {
            [$title, $body] = array_pad(array_map('trim', explode('|', $l, 2)), 2, '');

            return ['icon' => 'hex', 'title' => $title, 'text' => $body];
        }, $this->lines($text));
    }

    /** Keep the icon a feature already had (matched by title). @param list<array{icon: string, title: string, text: string}> $new @param array<int, array<string, string>> $old */
    private function withIcons(array $new, array $old): array
    {
        $icons = collect($old)->pluck('icon', 'title');

        return array_map(fn ($f) => ['icon' => $icons[$f['title']] ?? 'hex'] + $f, $new);
    }

    /** @param class-string<\Illuminate\Database\Eloquent\Model> $model */
    private function uniqueSlug(string $model, string $name): string
    {
        $base = Str::slug($name) ?: 'item';
        $slug = $base;
        for ($n = 2; $model::query()->where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    /** Every important website change is written to the platform activity log. */
    private function audit(string $what, string $description, ?array $old = null, ?array $new = null): void
    {
        PlatformActivity::record('website.'.$what, $description, null, $old, $new);
    }

    private function gate(Request $request): void
    {
        abort_unless($request->user()->can('platform'), 403);
    }
}
