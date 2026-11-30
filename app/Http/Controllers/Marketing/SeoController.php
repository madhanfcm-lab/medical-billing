<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Marketing\Site;
use App\Models\MarketingProduct;
use Illuminate\Http\Response;

/** sitemap.xml, robots.txt and the brand icon (also the favicon) of the company website. */
class SeoController extends Controller
{
    private const PAGES = [
        ['marketing.home', '1.0'], ['marketing.products', '0.9'], ['marketing.solutions', '0.7'], ['marketing.pricing', '0.8'],
        ['marketing.about', '0.6'], ['marketing.demo', '0.9'], ['marketing.contact', '0.6'], ['marketing.faq', '0.6'],
        ['marketing.privacy', '0.2'], ['marketing.terms', '0.2'],
    ];

    public function sitemap(): Response
    {
        $urls = collect(self::PAGES)->map(fn ($p) => [route($p[0]), $p[1]]);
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
        return response("User-agent: *\nAllow: /\nDisallow: /demo-checkout\n\nSitemap: ".route('marketing.sitemap')."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function icon(): Response
    {
        return response(Site::logoSvg(), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=300']);
    }
}
