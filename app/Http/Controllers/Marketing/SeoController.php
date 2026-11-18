<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/** sitemap.xml and robots.txt of the marketing host. */
class SeoController extends Controller
{
    private const PAGES = [
        ['marketing.home', '1.0'], ['marketing.features', '0.9'], ['marketing.specialties', '0.8'], ['marketing.pricing', '0.8'],
        ['marketing.how-it-works', '0.7'], ['marketing.about', '0.5'], ['marketing.demo', '0.9'], ['marketing.contact', '0.5'],
        ['marketing.faq', '0.6'], ['marketing.privacy', '0.2'], ['marketing.terms', '0.2'],
    ];

    public function sitemap(): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .collect(self::PAGES)->map(fn ($p) => '<url><loc>'.e(route($p[0])).'</loc><priority>'.$p[1].'</priority></url>')->implode('')
            .'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    public function robots(): Response
    {
        return response("User-agent: *\nAllow: /\n\nSitemap: ".route('marketing.sitemap')."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
