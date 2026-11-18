<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Support\MarketingContent;
use Illuminate\Contracts\View\View;

/** The product website's static pages. Their wording lives in App\Support\MarketingContent and the views. */
class PageController extends Controller
{
    public function home(): View
    {
        return view('marketing.home', ['features' => array_slice(MarketingContent::features(), 0, 6), 'specialties' => MarketingContent::specialties(), 'steps' => MarketingContent::steps()]);
    }

    public function features(): View
    {
        return view('marketing.features', ['features' => MarketingContent::features()]);
    }

    public function specialties(): View
    {
        return view('marketing.specialties', ['specialties' => MarketingContent::specialties(), 'levels' => MarketingContent::levelExplanations()]);
    }

    public function pricing(): View
    {
        return view('marketing.pricing', ['pricing' => MarketingContent::pricing()]);
    }

    public function howItWorks(): View
    {
        return view('marketing.how-it-works', ['steps' => MarketingContent::steps()]);
    }

    public function about(): View
    {
        return view('marketing.about');
    }

    public function contact(): View
    {
        return view('marketing.contact', ['contact' => MarketingContent::contact(), 'social' => MarketingContent::social()]);
    }

    public function faq(): View
    {
        return view('marketing.faq', ['faq' => MarketingContent::faq()]);
    }

    public function privacy(): View
    {
        return view('marketing.privacy');
    }

    public function terms(): View
    {
        return view('marketing.terms');
    }
}
