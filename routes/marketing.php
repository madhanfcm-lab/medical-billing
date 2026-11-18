<?php

use App\Http\Controllers\Marketing\DemoController;
use App\Http\Controllers\Marketing\PageController;
use App\Http\Controllers\Marketing\SeoController;
use App\Support\Hosts;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| The product's own website, on the marketing host (config/hosts.php), plus the root of the app and admin hosts.
| Loaded first from routes/web.php so these host-bound routes win over the older, host-less ones.
|--------------------------------------------------------------------------
*/
Route::domain(Hosts::host(Hosts::MARKETING))->name('marketing.')->group(function () {
    Route::get('/', [PageController::class, 'home'])->name('home');
    Route::get('/features', [PageController::class, 'features'])->name('features');
    Route::get('/specialties', [PageController::class, 'specialties'])->name('specialties');
    Route::get('/pricing', [PageController::class, 'pricing'])->name('pricing');
    Route::get('/how-it-works', [PageController::class, 'howItWorks'])->name('how-it-works');
    Route::get('/about', [PageController::class, 'about'])->name('about');
    Route::get('/contact', [PageController::class, 'contact'])->name('contact');
    Route::get('/faq', [PageController::class, 'faq'])->name('faq');
    Route::get('/privacy-policy', [PageController::class, 'privacy'])->name('privacy');
    Route::get('/terms-and-conditions', [PageController::class, 'terms'])->name('terms');
    Route::get('/book-a-demo', [DemoController::class, 'create'])->name('demo');
    Route::post('/book-a-demo', [DemoController::class, 'store'])->middleware('throttle:5,10')->name('demo.store');
    Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
    Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');
});

// www. only redirects to the bare marketing host (one canonical address).
Route::domain('www.'.Hosts::host(Hosts::MARKETING))->group(function () {
    Route::get('/{path?}', fn (?string $path = null) => redirect()->to(Hosts::url(Hosts::MARKETING, (string) $path), 301))
        ->where('path', '.*')->name('marketing.www-redirect');
});

// The bare app address has no page of its own: it goes to the dashboard, or to the sign-in page.
Route::domain(Hosts::host(Hosts::APP))->get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('app.root');

// The bare admin address goes to the platform panel, or to the sign-in page.
Route::domain(Hosts::host(Hosts::ADMIN))->get('/', fn () => redirect()->route(auth()->check() ? 'platform.organizations.index' : 'login'))->name('platform.root');
