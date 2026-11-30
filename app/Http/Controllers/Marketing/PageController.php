<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Marketing\Content;
use App\Models\MarketingFaq;
use App\Models\MarketingPlan;
use App\Models\MarketingProduct;
use Illuminate\Contracts\View\View;

/** The public pages. The wording lives in the database (edited under Website in the platform panel) with defaults in App\Marketing\Defaults. */
class PageController extends Controller
{
    public function home(): View
    {
        return view('marketing.home', ['products' => MarketingProduct::query()->shown()->get()]);
    }

    public function about(): View
    {
        return view('marketing.about');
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
        return view('marketing.solutions');
    }

    public function pricing(): View
    {
        $plans = MarketingPlan::query()->where('published', true)->orderBy('sort')->orderBy('id')->get();

        return view('marketing.pricing', ['plans' => $plans, 'matrix' => Content::featureMatrix($plans)]);
    }

    public function quote(): View
    {
        return view('marketing.quote', ['plans' => MarketingPlan::query()->where('published', true)->orderBy('sort')->get()]);
    }

    public function contact(): View
    {
        return view('marketing.contact');
    }

    public function demo(): View
    {
        return view('marketing.demo', ['products' => MarketingProduct::query()->shown()->get()]);
    }

    public function faq(): View
    {
        return view('marketing.faq', ['faqs' => MarketingFaq::query()->where('published', true)->orderBy('sort')->orderBy('id')->get()]);
    }

    public function privacy(): View
    {
        return view('marketing.legal', ['heading' => 'Privacy Policy', 'body' => Content::legal('privacy'), 'title' => 'Privacy Policy']);
    }

    public function terms(): View
    {
        return view('marketing.legal', ['heading' => 'Terms and Conditions', 'body' => Content::legal('terms'), 'title' => 'Terms and Conditions']);
    }
}
