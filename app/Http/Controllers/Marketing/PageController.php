<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Marketing\Content;
use App\Marketing\PageSchema;
use App\Models\MarketingFaq;
use App\Models\MarketingPage;
use App\Models\MarketingPlan;
use App\Models\MarketingProduct;
use Illuminate\Contracts\View\View;

/**
 * The public pages. Wording comes from marketing_pages (edited under Website > Pages in the platform panel) with the starting text in
 * App\Marketing\PageSchema; a page that is switched to draft answers 404 to visitors.
 */
class PageController extends Controller
{
    /** The page record for a built-in page, or a stand-in made from the defaults if the row is missing. 404 when it is a draft. */
    public static function page(string $slug, bool $preview = false): MarketingPage
    {
        $page = MarketingPage::slugged($slug);
        if (! $page) {
            $def = PageSchema::page($slug) ?? abort(404);
            $page = new MarketingPage(['slug' => $slug, 'title' => $def['title'], 'kind' => 'system', 'status' => 'published']);
        }
        abort_unless($preview || $page->isPublished(), 404);
        $page->previewing = $preview;

        return $page;
    }

    public function home(): View
    {
        return $this->show('home', 'marketing.home', ['products' => MarketingProduct::query()->shown()->get(), 'plans' => $this->plans()]);
    }

    public function features(): View
    {
        return $this->show('features', 'marketing.features', ['product' => MarketingProduct::query()->shown()->first()]);
    }

    public function about(): View
    {
        return $this->show('about', 'marketing.about');
    }

    public function products(): View
    {
        return view('marketing.products', ['products' => MarketingProduct::query()->shown()->get()]);
    }

    public function product(string $slug): View
    {
        $product = MarketingProduct::query()->shown()->where('slug', $slug)->firstOrFail();

        return view('marketing.product', ['product' => $product]);
    }

    public function solutions(): View
    {
        return $this->show('solutions', 'marketing.solutions');
    }

    public function pricing(): View
    {
        $plans = $this->plans();

        return $this->show('pricing', 'marketing.pricing', ['plans' => $plans, 'matrix' => Content::featureMatrix($plans)]);
    }

    public function quote(): View
    {
        return view('marketing.quote', ['plans' => $this->plans()]);
    }

    public function contact(): View
    {
        return $this->show('contact', 'marketing.contact');
    }

    public function demo(): View
    {
        return $this->show('demo', 'marketing.demo', ['products' => MarketingProduct::query()->shown()->get()]);
    }

    public function faq(): View
    {
        return $this->show('faq', 'marketing.faq', ['faqs' => MarketingFaq::query()->where('published', true)->orderBy('sort')->orderBy('id')->get()]);
    }

    public function privacy(): View
    {
        return $this->legal('privacy');
    }

    public function terms(): View
    {
        return $this->legal('terms');
    }

    /** A page the owner created under Website > Pages: headings and paragraphs only. */
    public function custom(string $slug): View
    {
        $page = MarketingPage::query()->where('slug', $slug)->where('kind', 'custom')->first();
        abort_unless($page && $page->isPublished(), 404);

        return view('marketing.custom', ['page' => $page]);
    }

    /** Shared with the platform's preview, which renders the very same views from the draft. @param array<string, mixed> $data */
    public static function render(string $slug, bool $preview = false): View
    {
        $controller = new self;
        $method = ['privacy' => 'privacy', 'terms' => 'terms'][$slug] ?? $slug;
        abort_unless(method_exists($controller, $method) && in_array($slug, array_column(PageSchema::systemPages(), 'slug'), true), 404);
        $controller->preview = $preview;

        return $controller->{$method}();
    }

    private bool $preview = false;

    /** @param array<string, mixed> $data */
    private function show(string $slug, string $view, array $data = []): View
    {
        return view($view, $data + ['page' => self::page($slug, $this->preview)]);
    }

    private function legal(string $slug): View
    {
        $page = self::page($slug, $this->preview);

        return view('marketing.legal', ['page' => $page, 'heading' => $page->title, 'body' => Content::legalHtml($page->t('body'))]);
    }

    private function plans()
    {
        return MarketingPlan::query()->where('published', true)->orderBy('sort')->orderBy('id')->get();
    }
}
