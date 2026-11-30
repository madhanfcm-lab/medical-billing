<?php

use App\Http\Controllers\Marketing\MediaController;
use App\Http\Controllers\Marketing\EnquiryController;
use App\Http\Controllers\Marketing\PageController;
use App\Http\Controllers\Marketing\SeoController;
use App\Http\Middleware\RootSiteGate;
use App\Support\Hosts;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| The company website. It answers at the bare address (local development, host separation off). With host separation on,
| SeparateHosts lets only the marketing host reach these routes (names starting "marketing."). A clinic's own address
| (alpha.yourapp.com, yourapp.com/alpha) never shows these pages (RootSiteGate). The host-bound roots come first so that "/" on
| the app and admin hosts is theirs, not the website's.
|--------------------------------------------------------------------------
*/
// www. only redirects to the bare marketing host (one canonical address).
Route::domain('www.'.Hosts::host(Hosts::MARKETING))->group(function () {
    Route::get('/{path?}', fn (?string $path = null) => redirect()->to(Hosts::url(Hosts::MARKETING, (string) $path), 301))
        ->where('path', '.*')->name('marketing.www-redirect');
});

// The bare app address has no page of its own: it goes to the dashboard, or to the sign-in page.
Route::domain(Hosts::host(Hosts::APP))->get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('app.root');

// The bare admin address goes to the platform panel, or to the sign-in page.
Route::domain(Hosts::host(Hosts::ADMIN))->get('/', fn () => redirect()->route(auth()->check() ? 'platform.organizations.index' : 'login'))->name('platform.root');

Route::middleware(RootSiteGate::class)->name('marketing.')->group(function () {
    Route::get('/', [PageController::class, 'home'])->name('home');
    Route::get('/about', [PageController::class, 'about'])->name('about');
    Route::get('/products', [PageController::class, 'products'])->name('products');
    Route::get('/products/{slug}', [PageController::class, 'product'])->where('slug', '[a-z0-9-]+')->name('products.show');
    Route::post('/products/{slug}/enquiry', [EnquiryController::class, 'store'])->defaults('form', 'product')->where('slug', '[a-z0-9-]+')->middleware('throttle:5,10')->name('products.enquiry');
    Route::get('/solutions', [PageController::class, 'solutions'])->name('solutions');
    Route::get('/pricing', [PageController::class, 'pricing'])->name('pricing');
    Route::get('/pricing/request-quotation', [PageController::class, 'quote'])->name('pricing.quote');
    Route::post('/pricing/request-quotation', [EnquiryController::class, 'store'])->defaults('form', 'quote')->middleware('throttle:5,10')->name('pricing.quote.store');
    Route::get('/contact', [PageController::class, 'contact'])->name('contact');
    Route::post('/contact', [EnquiryController::class, 'store'])->defaults('form', 'contact')->middleware('throttle:5,10')->name('contact.store');
    Route::get('/request-a-demo', [PageController::class, 'demo'])->name('demo');
    Route::post('/request-a-demo', [EnquiryController::class, 'store'])->defaults('form', 'demo')->middleware('throttle:5,10')->name('demo.store');
    Route::get('/faq', [PageController::class, 'faq'])->name('faq');
    Route::get('/privacy-policy', [PageController::class, 'privacy'])->name('privacy');
    Route::get('/terms-and-conditions', [PageController::class, 'terms'])->name('terms');

    // The website takes no online payments: the earlier demonstration checkout now leads to the quotation form.
    Route::redirect('/demo-checkout', '/pricing/request-quotation', 301)->name('old.checkout');
    Route::redirect('/demo-checkout/result', '/pricing/request-quotation', 301);

    Route::get('/media/{media}/{name}', [MediaController::class, 'show'])->whereNumber('media')->where('name', '[A-Za-z0-9._-]+')->name('media');

    Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
    Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');
    Route::get('/site-icon.svg', [SeoController::class, 'icon'])->name('icon');

    // Addresses of the earlier site keep working.
    Route::redirect('/book-a-demo', '/request-a-demo', 301)->name('old.demo');
    Route::get('/features', [PageController::class, 'features'])->name('features');
    Route::redirect('/specialties', '/solutions', 301)->name('old.specialties');
    Route::redirect('/how-it-works', '/#how-it-works', 301)->name('old.how');
    // Pages the owner creates under Website > Pages (headings and paragraphs) live under /p/.
    Route::get('/p/{slug}', [PageController::class, 'custom'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('custom');
});
