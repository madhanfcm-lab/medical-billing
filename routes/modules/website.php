<?php

use App\Http\Controllers\Platform\SiteEnquiryController;
use App\Http\Controllers\Platform\WebsiteController;
use App\Http\Controllers\Platform\WebsiteMediaController;
use App\Http\Controllers\Platform\WebsitePageController;
use Illuminate\Support\Facades\Route;

// The platform owner's tools for the company website: its enquiries inbox and its content editor (served on the admin host while host separation is on).
Route::middleware(['auth', 'active', 'can:platform'])->prefix('platform')->name('platform.')->group(function () {
    Route::get('/website-enquiries', [SiteEnquiryController::class, 'index'])->name('site-enquiries.index');
    Route::get('/website-enquiries/{enquiry}', [SiteEnquiryController::class, 'show'])->whereNumber('enquiry')->name('site-enquiries.show');
    Route::put('/website-enquiries/{enquiry}/status', [SiteEnquiryController::class, 'status'])->whereNumber('enquiry')->name('site-enquiries.status');
    Route::post('/website-enquiries/{enquiry}/notes', [SiteEnquiryController::class, 'note'])->whereNumber('enquiry')->name('site-enquiries.note');
    Route::put('/website-enquiries/{enquiry}/follow-up', [SiteEnquiryController::class, 'followUp'])->whereNumber('enquiry')->name('site-enquiries.follow-up');

    Route::get('/website-enquiries-export', [SiteEnquiryController::class, 'export'])->name('site-enquiries.export');

    Route::prefix('website')->name('website.')->group(function () {
        Route::get('/pages', [WebsitePageController::class, 'index'])->name('pages');
        Route::get('/pages/create', [WebsitePageController::class, 'create'])->name('pages.create');
        Route::post('/pages', [WebsitePageController::class, 'store'])->name('pages.store');
        Route::get('/pages/{page}/edit', [WebsitePageController::class, 'edit'])->whereNumber('page')->name('pages.edit');
        Route::put('/pages/{page}/draft', [WebsitePageController::class, 'saveDraft'])->whereNumber('page')->name('pages.draft');
        Route::post('/pages/{page}/publish', [WebsitePageController::class, 'publish'])->whereNumber('page')->name('pages.publish');
        Route::post('/pages/{page}/unpublish', [WebsitePageController::class, 'unpublish'])->whereNumber('page')->name('pages.unpublish');
        Route::post('/pages/{page}/discard', [WebsitePageController::class, 'discardDraft'])->whereNumber('page')->name('pages.discard');
        Route::put('/pages/{page}/seo', [WebsitePageController::class, 'saveSeo'])->whereNumber('page')->name('pages.seo');
        Route::get('/pages/{page}/preview', [WebsitePageController::class, 'preview'])->whereNumber('page')->name('pages.preview');
        Route::delete('/pages/{page}', [WebsitePageController::class, 'destroy'])->whereNumber('page')->name('pages.destroy');

        Route::get('/media', [WebsiteMediaController::class, 'index'])->name('media');
        Route::post('/media', [WebsiteMediaController::class, 'store'])->middleware('throttle:30,1')->name('media.store');
        Route::put('/media/{media}', [WebsiteMediaController::class, 'update'])->whereNumber('media')->name('media.update');
        Route::delete('/media/{media}', [WebsiteMediaController::class, 'destroy'])->whereNumber('media')->name('media.destroy');
        Route::get('/changes', [WebsiteController::class, 'changes'])->name('changes');

        Route::get('/', [WebsiteController::class, 'settings'])->name('settings');
        Route::put('/', [WebsiteController::class, 'saveSettings'])->name('settings.save');
        Route::get('/faq', [WebsiteController::class, 'faqs'])->name('faqs');
        Route::put('/faq', [WebsiteController::class, 'saveFaqs'])->name('faqs.save');
        Route::get('/pricing', [WebsiteController::class, 'plans'])->name('plans');
        Route::put('/pricing', [WebsiteController::class, 'savePlans'])->name('plans.save');
        Route::get('/products', [WebsiteController::class, 'products'])->name('products');
        Route::get('/products/create', [WebsiteController::class, 'createProduct'])->name('products.create');
        Route::post('/products', [WebsiteController::class, 'saveProduct'])->name('products.store');
        Route::get('/products/{product}/edit', [WebsiteController::class, 'editProduct'])->whereNumber('product')->name('products.edit');
        Route::put('/products/{product}', [WebsiteController::class, 'saveProduct'])->whereNumber('product')->name('products.update');
    });
});
