<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\WebsiteArticle;
use App\Support\SiteImages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Website → Articles: the dental advice blog (each article is a page search engines can find). */
class ArticleController extends Controller
{
    public function index(): View
    {
        return view('website-admin.articles.index', ['articles' => WebsiteArticle::query()->orderByDesc('published_at')->orderByDesc('id')->get()]);
    }

    public function create(): View
    {
        return view('website-admin.articles.form', ['article' => new WebsiteArticle(['is_published' => true, 'published_at' => now()])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $article = new WebsiteArticle($this->data($request));
        $article->save();

        return redirect()->route('website.articles.index')->with('success', "“{$article->title}” saved.");
    }

    public function edit(WebsiteArticle $article): View
    {
        return view('website-admin.articles.form', ['article' => $article]);
    }

    public function update(Request $request, WebsiteArticle $article): RedirectResponse
    {
        $article->update($this->data($request, $article));

        return redirect()->route('website.articles.index')->with('success', "“{$article->title}” updated.");
    }

    public function destroy(WebsiteArticle $article): RedirectResponse
    {
        SiteImages::delete($article->image_path);
        $article->delete();

        return redirect()->route('website.articles.index')->with('success', __('Article removed.'));
    }

    /** @return array<string, mixed> */
    private function data(Request $request, ?WebsiteArticle $article = null): array
    {
        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('title')))]);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:100', org_unique('website_articles', 'slug')->ignore($article?->id)],
            'excerpt' => ['required', 'string', 'max:300'],
            'body' => ['required', 'string', 'max:30000'],
            'author' => ['nullable', 'string', 'max:100'],
            'published_at' => ['nullable', 'date_format:Y-m-d'],
            'is_published' => ['nullable', 'boolean'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:170'],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'remove_image' => ['nullable', 'boolean'],
        ], [
            'title.required' => 'Give the article a title.', 'excerpt.required' => 'Write a one or two sentence summary.', 'body.required' => 'The article has no text yet.',
            'slug.unique' => 'Another article already has this web address.',
        ]);

        $out = collect($data)->only(['title', 'slug', 'excerpt', 'body', 'author', 'seo_title', 'seo_description'])->map(fn ($v) => filled($v) ? $v : null)->all();
        $out['is_published'] = $request->boolean('is_published');
        $out['published_at'] = filled($data['published_at'] ?? null) ? $data['published_at'].' 00:00:00' : ($article?->published_at ?? now());

        if ($request->hasFile('image')) {
            $out['image_path'] = SiteImages::store($request->file('image'), 1400);
            SiteImages::delete($article?->image_path);
        } elseif ($request->boolean('remove_image') && $article) {
            SiteImages::delete($article->image_path);
            $out['image_path'] = null;
        }

        return $out;
    }
}
