<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Marketing\Site;
use App\Models\MarketingPage;
use App\Models\MarketingProduct;
use Illuminate\Http\Response;

/** sitemap.xml, robots.txt and the brand icon (also the favicon) of the company website. Only published, indexable pages are listed. */
class SeoController extends Controller
{
    private const PRIORITY = ['home' => '1.0', 'features' => '0.9', 'demo' => '0.9', 'pricing' => '0.8', 'solutions' => '0.7', 'privacy' => '0.2', 'terms' => '0.2'];

    private const ROUTES = [
        'home' => 'marketing.home', 'features' => 'marketing.features', 'solutions' => 'marketing.solutions', 'about' => 'marketing.about',
        'pricing' => 'marketing.pricing', 'contact' => 'marketing.contact', 'demo' => 'marketing.demo', 'faq' => 'marketing.faq',
        'privacy' => 'marketing.privacy', 'terms' => 'marketing.terms',
    ];

    public function sitemap(): Response
    {
        $urls = collect();
        foreach (MarketingPage::query()->where('status', 'published')->where('noindex', false)->orderBy('sort')->get() as $page) {
            if ($page->isSystem() && isset(self::ROUTES[$page->slug])) {
                $urls->push([route(self::ROUTES[$page->slug]), self::PRIORITY[$page->slug] ?? '0.6']);
            } elseif (! $page->isSystem()) {
                $urls->push([route('marketing.custom', $page->slug), '0.5']);
            }
        }
        foreach (MarketingProduct::query()->shown()->get() as $product) {
            $urls->push([route('marketing.products.show', $product->slug), '0.8']);
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .$urls->map(fn ($u) => '<url><loc>'.e($u[0]).'</loc><priority>'.$u[1].'</priority></url>')->implode('')
            .'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    public function robots(): Response
    {
        // "Ask search engines not to index the website" (Website settings) keeps a site that is not ready out of search results.
        $body = Site::get('seo.allow_indexing', '1') === '1'
            ? "User-agent: *\nAllow: /\n\nSitemap: ".route('marketing.sitemap')."\n"
            : "User-agent: *\nDisallow: /\n";

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function icon(): Response
    {
        return response(Site::logoSvg(), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=300']);
    }
}
