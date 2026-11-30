<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Marketing\PageController as PublicPages;
use App\Marketing\PageSchema;
use App\Models\MarketingMedia;
use App\Models\MarketingPage;
use App\Models\PlatformActivity;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The platform owner's page editor. Wording is saved as a draft, previewed on the real page, and only goes live when it is published
 * (with a confirmation). SEO fields apply when saved. Every change is written to the platform activity log.
 */
class WebsitePageController extends Controller
{
    /** Addresses a custom page may not take, because a built-in page or the application already uses them. */
    private const RESERVED = ['login', 'logout', 'register', 'dashboard', 'platform', 'patient', 'api', 'admin', 'start', 'media', 'p', 'storage', 'build'];

    public function index(Request $request): View
    {
        $this->gate($request);

        return view('platform.website.pages', ['pages' => MarketingPage::query()->orderBy('sort')->orderBy('id')->get()]);
    }

    public function create(Request $request): View
    {
        $this->gate($request);

        return view('platform.website.page-create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate($request);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
        ]);
        $slug = $data['slug'] ?: Str::slug($data['title']);
        if ($slug === '' || in_array($slug, self::RESERVED, true) || PageSchema::page($slug) || MarketingPage::query()->where('slug', $slug)->exists()) {
            return back()->withInput()->withErrors(['slug' => __('That address is already used or not allowed. Choose another.')]);
        }

        $page = MarketingPage::query()->create([
            'slug' => $slug, 'title' => $data['title'], 'kind' => 'custom', 'status' => 'draft', 'sort' => 500,
            'content' => ['body' => ''], 'updated_by' => $request->user()->id,
        ]);
        $this->audit('page.created', 'Created page '.$page->title.' (/p/'.$page->slug.')');

        return redirect()->route('platform.website.pages.edit', $page)->with('success', __('Page created as a draft.'));
    }

    public function edit(Request $request, MarketingPage $page): View
    {
        $this->gate($request);
        $fields = $page->isSystem() ? (PageSchema::page($page->slug)['fields'] ?? []) : ['body' => ['', 'textarea', 'Use "## Heading" for headings and a blank line between paragraphs.']];
        $working = $page->draft ?? ($page->content ?? []);
        $values = [];
        foreach ($fields as $key => $f) {
            $values[$key] = (string) ($working[$key] ?? ($page->isSystem() ? $f[0] : ''));
        }

        return view('platform.website.page-edit', ['page' => $page, 'fields' => $fields, 'values' => $values, 'media' => MarketingMedia::query()->latest('id')->get()]);
    }

    /** Save the wording as a draft (the live page does not change). */
    public function saveDraft(Request $request, MarketingPage $page): RedirectResponse
    {
        $this->gate($request);
        $fields = $this->fieldsOf($page);
        $rules = ['title' => ['required', 'string', 'max:150']];
        foreach ($fields as $key => $f) {
            $rules['f.'.$this->input($key)] = ['nullable', 'string', 'max:'.($f[1] === 'text' ? 300 : 20000)];
        }
        $data = $request->validate($rules);

        $draft = [];
        foreach ($fields as $key => $f) {
            $draft[$key] = trim((string) ($data['f'][$this->input($key)] ?? ''));
        }
        $page->update(['title' => $data['title'], 'draft' => $draft, 'updated_by' => $request->user()->id]);
        $this->audit('page.draft', 'Saved draft of '.$page->title);

        return redirect()->route('platform.website.pages.edit', $page)->with('success', __('Draft saved. The live page has not changed; preview it, then publish.'));
    }

    /** Make the draft the live wording. Needs the confirmation box. */
    public function publish(Request $request, MarketingPage $page): RedirectResponse
    {
        $this->gate($request);
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => __('Tick the confirmation to publish.')]);

        $page->update([
            'content' => $page->draft ?? ($page->content ?? []), 'draft' => null, 'status' => 'published',
            'published_at' => now(), 'published_by' => $request->user()->id, 'updated_by' => $request->user()->id,
        ]);
        $this->audit('page.published', 'Published '.$page->title);

        return redirect()->route('platform.website.pages.edit', $page)->with('success', __('Published. Visitors now see this wording.'));
    }

    public function discardDraft(Request $request, MarketingPage $page): RedirectResponse
    {
        $this->gate($request);
        $page->update(['draft' => null, 'updated_by' => $request->user()->id]);
        $this->audit('page.draft_discarded', 'Discarded the draft of '.$page->title);

        return redirect()->route('platform.website.pages.edit', $page)->with('success', __('Draft discarded.'));
    }

    public function unpublish(Request $request, MarketingPage $page): RedirectResponse
    {
        $this->gate($request);
        abort_if($page->slug === 'home', 422, __('The home page cannot be taken offline.'));
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => __('Tick the confirmation to take the page offline.')]);
        $page->update(['status' => 'draft', 'updated_by' => $request->user()->id]);
        $this->audit('page.unpublished', 'Took '.$page->title.' offline');

        return redirect()->route('platform.website.pages.edit', $page)->with('success', __('The page is offline. Visitors get "not found".'));
    }

    /** SEO and listing fields. These apply as soon as they are saved. */
    public function saveSeo(Request $request, MarketingPage $page): RedirectResponse
    {
        $this->gate($request);
        $data = $request->validate([
            'meta_title' => ['nullable', 'string', 'max:120'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'og_title' => ['nullable', 'string', 'max:120'],
            'og_description' => ['nullable', 'string', 'max:300'],
            'og_image_id' => ['nullable', 'integer', Rule::exists('marketing_media', 'id')],
            'canonical_url' => ['nullable', 'url:https', 'max:255'],
            'noindex' => ['nullable', 'boolean'],
            'show_in_nav' => ['nullable', 'boolean'],
            'nav_label' => ['nullable', 'string', 'max:40'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
            'slug' => $page->isSystem() ? ['prohibited'] : ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('marketing_pages', 'slug')->ignore($page->id), Rule::notIn(self::RESERVED)],
        ]);
        if (! $page->isSystem() && PageSchema::page($data['slug'])) {
            return back()->withErrors(['slug' => __('That address belongs to a built-in page.')]);
        }

        $page->update([
            'meta_title' => $data['meta_title'] ?? null, 'meta_description' => $data['meta_description'] ?? null, 'og_title' => $data['og_title'] ?? null,
            'og_description' => $data['og_description'] ?? null, 'og_image_id' => $data['og_image_id'] ?? null, 'canonical_url' => $data['canonical_url'] ?? null,
            'noindex' => $request->boolean('noindex'), 'show_in_nav' => $request->boolean('show_in_nav'), 'nav_label' => $data['nav_label'] ?? null,
            'sort' => (int) ($data['sort'] ?? $page->sort), 'updated_by' => $request->user()->id,
        ] + ($page->isSystem() ? [] : ['slug' => $data['slug']]));
        $this->audit('page.seo', 'Changed SEO and listing of '.$page->title);

        return redirect()->route('platform.website.pages.edit', $page)->with('success', __('SEO and listing saved.'));
    }

    public function destroy(Request $request, MarketingPage $page): RedirectResponse
    {
        $this->gate($request);
        abort_if($page->isSystem(), 422, __('Built-in pages cannot be deleted. Switch them offline instead.'));
        $title = $page->title;
        $page->delete();
        $this->audit('page.deleted', 'Deleted page '.$title);

        return redirect()->route('platform.website.pages')->with('success', __('Page deleted.'));
    }

    /** The real page, rendered from the draft, for the signed-in platform owner only. */
    public function preview(Request $request, MarketingPage $page): View
    {
        $this->gate($request);
        if (! $page->isSystem()) {
            $page->previewing = true;

            return view('marketing.custom', ['page' => $page, 'previewing' => true]);
        }

        return PublicPages::render($page->slug, true);
    }

    /** @return array<string, array<int, mixed>> */
    private function fieldsOf(MarketingPage $page): array
    {
        return $page->isSystem() ? (PageSchema::page($page->slug)['fields'] ?? []) : ['body' => ['', 'textarea']];
    }

    /** Dots are not allowed in form field names, so a field key like "hero.heading" is posted as "hero__heading". */
    private function input(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    private function audit(string $what, string $description): void
    {
        PlatformActivity::record('website.'.$what, $description);
    }

    private function gate(Request $request): void
    {
        abort_unless($request->user()->can('platform'), 403);
    }
}
