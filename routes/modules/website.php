<?php

use App\Http\Controllers\Platform\SiteEnquiryController;
use App\Http\Controllers\Platform\WebsiteController;
use Illuminate\Support\Facades\Route;

// The platform owner's tools for the company website: its enquiries inbox and its content editor (served on the admin host while host separation is on).
Route::middleware(['auth', 'active', 'can:platform'])->prefix('platform')->name('platform.')->group(function () {
    Route::get('/website-enquiries', [SiteEnquiryController::class, 'index'])->name('site-enquiries.index');
    Route::get('/website-enquiries/{enquiry}', [SiteEnquiryController::class, 'show'])->whereNumber('enquiry')->name('site-enquiries.show');
    Route::put('/website-enquiries/{enquiry}/status', [SiteEnquiryController::class, 'status'])->whereNumber('enquiry')->name('site-enquiries.status');
    Route::post('/website-enquiries/{enquiry}/notes', [SiteEnquiryController::class, 'note'])->whereNumber('enquiry')->name('site-enquiries.note');
    Route::put('/website-enquiries/{enquiry}/follow-up', [SiteEnquiryController::class, 'followUp'])->whereNumber('enquiry')->name('site-enquiries.follow-up');

    Route::prefix('website')->name('website.')->group(function () {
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
