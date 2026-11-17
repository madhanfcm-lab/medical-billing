<?php

use App\Http\Controllers\AppointmentCalendarController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\ClinicRegistrationController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\BranchSwitchController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DoctorController;
use App\Http\Controllers\DoctorScheduleController;
use App\Http\Controllers\EmiPlanActionController;
use App\Http\Controllers\EmiPlanController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\FollowUpController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoicePaymentController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PatientPaymentController;
use App\Http\Controllers\PatientPortalController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\Platform\ImpersonationController;
use App\Http\Controllers\Platform\OrganizationController;
use App\Http\Controllers\Portal\AuthController as PortalAuthController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicWebsiteController;
use App\Http\Controllers\RazorpayWebhookController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SalaryPaymentController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SiteMediaController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VisitController;
use App\Http\Controllers\Website\AppearanceController;
use App\Http\Controllers\Website\ArticleController;
use App\Http\Controllers\Website\CaseController;
use App\Http\Controllers\Website\ContentController;
use App\Http\Controllers\Website\GalleryController;
use App\Http\Controllers\Website\SeoController;
use App\Http\Controllers\Website\TreatmentController;
use App\Http\Controllers\Website\VisitorController;
use App\Http\Controllers\WebsiteTrackController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Dental Clinic Website (Harya Dental Care, Kundrathur)
|--------------------------------------------------------------------------
*/
Route::middleware('track.visit')->group(function () {
    Route::get('/', [PublicWebsiteController::class, 'home'])->name('home');
    Route::get('/about', [PublicWebsiteController::class, 'about'])->name('site.about');
    Route::get('/treatments', [PublicWebsiteController::class, 'treatments'])->name('site.treatments');
    Route::get('/treatments/{slug}', [PublicWebsiteController::class, 'treatment'])->where('slug', '[a-z0-9-]+')->name('site.treatment');
    Route::get('/team', [PublicWebsiteController::class, 'doctors'])->name('site.doctors');   // not /doctors: that is the staff screen
    Route::get('/team/{slug}', [PublicWebsiteController::class, 'doctor'])->where('slug', '[a-z0-9-]+')->name('site.doctor');
    Route::get('/technology', [PublicWebsiteController::class, 'technology'])->name('site.technology');
    Route::get('/patient-resources', [PublicWebsiteController::class, 'resources'])->name('site.resources');
    Route::get('/gallery', [PublicWebsiteController::class, 'gallery'])->name('site.gallery');
    Route::get('/contact', [PublicWebsiteController::class, 'contact'])->name('site.contact');
    // (the slug pattern leaves the staff screen /branches/create alone)
    Route::get('/branches/{slug}', [PublicWebsiteController::class, 'location'])->where('slug', '(?!create$)[a-z0-9-]+')->name('site.location');
    Route::redirect('/locations/{slug}', '/branches/{slug}', 301)->where('slug', '[a-z0-9-]+');
    Route::get('/blog', [PublicWebsiteController::class, 'blog'])->name('site.blog');
    Route::get('/blog/{slug}', [PublicWebsiteController::class, 'article'])->where('slug', '[a-z0-9-]+')->name('site.article');
    Route::get('/book', [PublicWebsiteController::class, 'book'])->name('site.book');
    Route::get('/privacy', [PublicWebsiteController::class, 'privacy'])->name('site.privacy');
});
Route::get('/sitemap.xml', [PublicWebsiteController::class, 'sitemap'])->name('site.sitemap');
Route::get('/robots.txt', [PublicWebsiteController::class, 'robots'])->name('site.robots');
Route::post('/track', WebsiteTrackController::class)->middleware('throttle:120,1')->name('site.track');
Route::post('/enquiry', [PublicWebsiteController::class, 'enquiry'])->middleware('throttle:website-booking')->name('public.enquiry');

// The patient portal: a patient's own sign-in (separate from staff) to see their visits, treatment, bills and payments.
Route::prefix('patient')->name('portal.')->group(function () {
    Route::middleware('guest:patient')->group(function () {
        Route::get('/login', [PortalAuthController::class, 'create'])->name('login');
        Route::post('/login', [PortalAuthController::class, 'store'])->name('login.store');
    });
    Route::middleware(['auth:patient', 'portal'])->group(function () {
        Route::post('/logout', [PortalAuthController::class, 'destroy'])->name('logout');
        Route::post('/exit-view', [PortalAuthController::class, 'exitView'])->name('exit-view');
        Route::get('/password', [PortalAuthController::class, 'password'])->name('password');
        Route::put('/password', [PortalAuthController::class, 'updatePassword'])->name('password.update');
        Route::get('/', [PortalController::class, 'home'])->name('home');
        Route::get('/visits', [PortalController::class, 'visits'])->name('visits');
        Route::get('/visits/{id}', [PortalController::class, 'visit'])->whereNumber('id')->name('visit');
        Route::get('/bills', [PortalController::class, 'bills'])->name('bills');
        Route::get('/bills/{id}', [PortalController::class, 'bill'])->whereNumber('id')->name('bill');
    });
});

// Dedicated URLs for Admin & Staff Panel
Route::get('/portal', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
})->name('portal');

Route::get('/admin', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
})->name('admin');

Route::get('/site-media/{file}', SiteMediaController::class)->name('site.media');
Route::get('/brand/logo', [BrandController::class, 'logo'])->name('brand.logo');
Route::get('/brand/login-image', [BrandController::class, 'loginImage'])->name('brand.login-image');

// Razorpay calls this itself (no login, no CSRF token); the signature is what proves it is Razorpay.
Route::post('/webhooks/razorpay', RazorpayWebhookController::class)->name('webhooks.razorpay');

// Invoices for the platform owner (any customer) and a clinic's own admin (theirs).
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/subscription-invoices/{payment}', [SubscriptionController::class, 'invoice'])->name('subscription.invoice');
    Route::get('/subscription-invoices/{payment}/pdf', [SubscriptionController::class, 'invoicePdf'])->name('subscription.invoice.pdf');
});

Route::middleware('guest')->group(function () {
    Route::get('/start', [ClinicRegistrationController::class, 'create'])->name('register-clinic');
    Route::post('/start', [ClinicRegistrationController::class, 'store'])->middleware('throttle:6,1')->name('register-clinic.store');
});

// The platform owner's panel: every customer, and how many branches each pays for.
Route::middleware(['auth', 'active', 'can:platform'])->prefix('platform')->name('platform.')->group(function () {
    Route::get('/organizations', [OrganizationController::class, 'index'])->name('organizations.index');
    Route::get('/organizations/create', [OrganizationController::class, 'create'])->name('organizations.create');
    Route::post('/organizations', [OrganizationController::class, 'store'])->name('organizations.store');
    Route::get('/payments', [OrganizationController::class, 'payments'])->name('payments.index');
    Route::get('/activity', [OrganizationController::class, 'activity'])->name('activity.index');
    Route::post('/organizations/{organization}/payments', [OrganizationController::class, 'recordPayment'])->name('organizations.payments.store');
    Route::delete('/organization-payments/{payment}', [OrganizationController::class, 'undoPayment'])->name('organization-payments.destroy');
    Route::post('/organizations/{organization}/impersonate', [ImpersonationController::class, 'start'])->name('organizations.impersonate');
    Route::post('/organizations/{organization}/reset-password', [OrganizationController::class, 'resetPassword'])->name('organizations.reset-password');
    Route::get('/organizations/{organization}/edit', [OrganizationController::class, 'edit'])->name('organizations.edit');
    Route::put('/organizations/{organization}', [OrganizationController::class, 'update'])->name('organizations.update');
});

// E-mail confirmation (new clinics that signed themselves up)
Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])->middleware('throttle:6,1')->name('verification.send');
    Route::post('/impersonation/stop', [ImpersonationController::class, 'stop'])->name('impersonation.stop');
});

Route::middleware(['auth', 'active', 'verified.if.required', 'branch', 'subscription'])->group(function () {
    Route::post('/branch/switch', BranchSwitchController::class)->name('branch.switch');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::view('/help', 'help')->name('help');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    // Patients: reception/admin manage, doctors view
    Route::middleware('permission:patients.view')->group(function () {
        Route::get('/patients/search', [PatientController::class, 'search'])->name('patients.search');
        Route::get('/patients/{patient}/open-bills', [PatientController::class, 'openBills'])->middleware('permission:invoices.view')->name('patients.open-bills');
        Route::get('/patients', [PatientController::class, 'index'])->name('patients.index');
    });
    Route::middleware('permission:patients.manage')->group(function () {
        Route::get('/patients/create', [PatientController::class, 'create'])->name('patients.create');
        Route::post('/patients', [PatientController::class, 'store'])->name('patients.store');
        Route::get('/patients/{patient}/edit', [PatientController::class, 'edit'])->name('patients.edit');
        Route::put('/patients/{patient}', [PatientController::class, 'update'])->name('patients.update');
    });
    Route::middleware('permission:patients.manage')->prefix('patients/{patient}/portal')->name('patients.portal.')->group(function () {
        Route::post('/', [PatientPortalController::class, 'store'])->name('store');
        Route::post('/reset', [PatientPortalController::class, 'reset'])->name('reset');
        Route::post('/toggle', [PatientPortalController::class, 'toggle'])->name('toggle');
        Route::post('/view-as', [PatientPortalController::class, 'viewAs'])->name('view-as');
    });
    Route::get('/patients/{patient}', [PatientController::class, 'show'])
        ->middleware('permission:patients.view')->name('patients.show');

    // Visits
    Route::middleware('permission:visits.view')->group(function () {
        Route::get('/visits', [VisitController::class, 'index'])->name('visits.index');
    });
    Route::middleware('permission:visits.manage')->group(function () {
        Route::get('/visits/create', [VisitController::class, 'create'])->name('visits.create');
        Route::post('/visits', [VisitController::class, 'store'])->name('visits.store');
        Route::get('/visits/{visit}/edit', [VisitController::class, 'edit'])->name('visits.edit');
        Route::put('/visits/{visit}', [VisitController::class, 'update'])->name('visits.update');
    });
    Route::get('/visits/{visit}', [VisitController::class, 'show'])->middleware('permission:visits.view')->name('visits.show');

    // Billing
    Route::middleware('permission:invoices.view')->group(function () {
        Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    });
    Route::middleware('permission:invoices.create')->group(function () {
        Route::get('/invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
        Route::post('/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
    });
    Route::middleware('permission:invoices.view')->group(function () {
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('/invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');
        Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    });
    Route::post('/invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->middleware('permission:invoices.cancel')->name('invoices.cancel');
    Route::post('/invoices/{invoice}/payments', [InvoicePaymentController::class, 'store'])->middleware('permission:payments.collect')->name('invoices.payments.store');

    Route::get('/payments', [PaymentController::class, 'index'])->middleware('permission:payments.collect')->name('payments.index');
    Route::get('/receipts/batch/{ref}', [PaymentController::class, 'batch'])->whereUuid('ref')->name('payments.batch');
    Route::get('/receipts/batch/{ref}/pdf', [PaymentController::class, 'batchPdf'])->whereUuid('ref')->name('payments.batch.pdf');
    Route::post('/patients/{patient}/payments', [PatientPaymentController::class, 'store'])->middleware('permission:payments.collect')->name('patients.payments.store');
    Route::get('/payments/{payment}/receipt', [PaymentController::class, 'receipt'])->name('payments.receipt');
    Route::get('/payments/{payment}/receipt.pdf', [PaymentController::class, 'pdf'])->name('payments.receipt.pdf');

    // EMI plans
    Route::middleware('permission:emi.view')->group(function () {
        Route::get('/emi-plans', [EmiPlanController::class, 'index'])->name('emi-plans.index');
        Route::get('/emi-dues', [EmiPlanController::class, 'dues'])->name('emi-plans.dues');
    });
    Route::middleware('permission:emi.manage')->group(function () {
        Route::get('/emi-plans/create', [EmiPlanController::class, 'create'])->name('emi-plans.create');
        Route::post('/emi-plans/preview', [EmiPlanController::class, 'preview'])->name('emi-plans.preview');
        Route::post('/emi-plans', [EmiPlanController::class, 'store'])->name('emi-plans.store');
        Route::post('/emi-plans/{emiPlan}/payments', [EmiPlanActionController::class, 'collect'])->name('emi-plans.collect');
    });
    Route::get('/emi-plans/{emiPlan}', [EmiPlanController::class, 'show'])->middleware('permission:emi.view')->name('emi-plans.show');
    Route::post('/emi-plans/{emiPlan}/reschedule', [EmiPlanActionController::class, 'reschedule'])->middleware('permission:emi.reschedule')->name('emi-plans.reschedule');
    Route::middleware('permission:emi.cancel')->group(function () {
        Route::post('/emi-plans/{emiPlan}/cancel', [EmiPlanActionController::class, 'cancel'])->name('emi-plans.cancel');
        Route::post('/emi-plans/{emiPlan}/default', [EmiPlanActionController::class, 'markDefaulted'])->name('emi-plans.default');
        Route::post('/emi-plans/{emiPlan}/reactivate', [EmiPlanActionController::class, 'reactivate'])->name('emi-plans.reactivate');
    });

    // Appointments
    // The calendar and its feeds come first, so "/appointments/calendar" is never read as an appointment's id.
    Route::middleware('permission:appointments.view')->prefix('appointments/calendar')->name('appointments.calendar')->group(function () {
        Route::get('/', [AppointmentCalendarController::class, 'index']);
        Route::get('/events', [AppointmentCalendarController::class, 'events'])->name('.events');
        Route::get('/availability', [AppointmentCalendarController::class, 'availability'])->name('.availability');
        Route::get('/slots', [AppointmentCalendarController::class, 'slots'])->name('.slots');
    });
    Route::middleware('permission:appointments.manage')->group(function () {
        Route::post('/appointments/{appointment}/reschedule', [AppointmentCalendarController::class, 'reschedule'])->name('appointments.reschedule');
        Route::get('/appointments/create', [AppointmentController::class, 'create'])->name('appointments.create');
        Route::post('/appointments', [AppointmentController::class, 'store'])->name('appointments.store');
        Route::get('/appointments/{appointment}/edit', [AppointmentController::class, 'edit'])->name('appointments.edit');
        Route::put('/appointments/{appointment}', [AppointmentController::class, 'update'])->name('appointments.update');
        Route::post('/appointments/{appointment}/confirm', [AppointmentController::class, 'confirm'])->name('appointments.confirm');
        Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])->name('appointments.cancel');
        Route::post('/appointments/{appointment}/no-show', [AppointmentController::class, 'noShow'])->name('appointments.no-show');
        Route::post('/appointments/{appointment}/check-in', [AppointmentController::class, 'checkIn'])->name('appointments.check-in');
    });
    // Completing is for whoever is allowed to by the policy (the front desk, or the doctor it is with).
    Route::post('/appointments/{appointment}/complete', [AppointmentController::class, 'complete'])->middleware('permission:appointments.view')->name('appointments.complete');
    Route::middleware('permission:appointments.view')->group(function () {
        Route::get('/appointments', [AppointmentController::class, 'index'])->name('appointments.index');
        Route::get('/appointments/{appointment}', [AppointmentController::class, 'show'])->name('appointments.show');
        Route::get('/appointments/{appointment}/slip', [AppointmentController::class, 'slip'])->name('appointments.slip');
    });

    // Enquiries (the website form, phone calls, walk-ins)
    Route::middleware('permission:enquiries.manage')->group(function () {
        Route::get('/enquiries/create', [EnquiryController::class, 'create'])->name('enquiries.create');
        Route::post('/enquiries', [EnquiryController::class, 'store'])->name('enquiries.store');
        Route::post('/enquiries/{enquiry}/contacted', [EnquiryController::class, 'contacted'])->name('enquiries.contacted');
        Route::post('/enquiries/{enquiry}/note', [EnquiryController::class, 'note'])->name('enquiries.note');
        Route::post('/enquiries/{enquiry}/close', [EnquiryController::class, 'close'])->name('enquiries.close');
        Route::post('/enquiries/{enquiry}/reopen', [EnquiryController::class, 'reopen'])->name('enquiries.reopen');
        Route::post('/enquiries/{enquiry}/book', [EnquiryController::class, 'book'])->name('enquiries.book');
    });
    Route::middleware('permission:enquiries.view')->group(function () {
        Route::get('/enquiries', [EnquiryController::class, 'index'])->name('enquiries.index');
        Route::get('/enquiries/{enquiry}', [EnquiryController::class, 'show'])->name('enquiries.show');
    });

    // Follow-ups
    Route::get('/follow-ups', [FollowUpController::class, 'index'])->middleware('permission:followups.view')->name('follow-ups.index');
    Route::middleware('permission:followups.manage')->group(function () {
        Route::get('/follow-ups/create', [FollowUpController::class, 'create'])->name('follow-ups.create');
        Route::post('/follow-ups', [FollowUpController::class, 'store'])->name('follow-ups.store');
        Route::get('/follow-ups/{followUp}/edit', [FollowUpController::class, 'edit'])->name('follow-ups.edit');
        Route::put('/follow-ups/{followUp}', [FollowUpController::class, 'update'])->name('follow-ups.update');
        Route::post('/follow-ups/{followUp}/contact', [FollowUpController::class, 'contact'])->name('follow-ups.contact');
        Route::post('/follow-ups/{followUp}/complete', [FollowUpController::class, 'complete'])->name('follow-ups.complete');
        Route::post('/follow-ups/{followUp}/reschedule', [FollowUpController::class, 'reschedule'])->name('follow-ups.reschedule');
        Route::post('/follow-ups/{followUp}/cancel', [FollowUpController::class, 'cancel'])->name('follow-ups.cancel');
    });
    Route::get('/follow-ups/{followUp}', [FollowUpController::class, 'show'])->middleware('permission:followups.view')->name('follow-ups.show');

    // Attendance
    Route::middleware('permission:attendance.view')->group(function () {
        Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::get('/attendance/monthly', [AttendanceController::class, 'monthly'])->name('attendance.monthly');
    });
    Route::post('/attendance', [AttendanceController::class, 'store'])->middleware('permission:attendance.manage')->name('attendance.store');

    // Employees & salary entries (admin)
    Route::middleware('permission:employees.manage')->group(function () {
        Route::post('/employees/sync-logins', [EmployeeController::class, 'syncLogins'])->name('employees.sync-logins');
        Route::resource('employees', EmployeeController::class);
    });
    Route::middleware('permission:salary.manage')->group(function () {
        Route::resource('salary-payments', SalaryPaymentController::class)->except('show');
    });

    // Reports
    Route::middleware('permission:reports.view')->prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/{report}', [ReportController::class, 'show'])->name('show');
        Route::get('/{report}/excel', [ReportController::class, 'excel'])->name('excel');
        Route::get('/{report}/pdf', [ReportController::class, 'pdf'])->name('pdf');
    });

    // The clinic's own subscription (admin): cost, cover, how to pay, invoices
    Route::middleware('permission:settings.manage')->group(function () {
        Route::get('/subscription', [SubscriptionController::class, 'show'])->name('subscription.show');
        Route::post('/subscription/pay', [SubscriptionController::class, 'pay'])->name('subscription.pay');
        Route::post('/subscription/verify', [SubscriptionController::class, 'verify'])->name('subscription.verify');
    });

    // Website management (admin)
    Route::middleware('permission:website.manage')->prefix('website')->name('website.')->group(function () {
        Route::get('/', [ContentController::class, 'edit'])->name('content');
        Route::put('/', [ContentController::class, 'update'])->name('content.update');
        Route::post('/treatments/load-starters', [TreatmentController::class, 'loadStarters'])->name('treatments.load-starters');
        Route::resource('treatments', TreatmentController::class)->except('show');
        Route::get('/visitors', [VisitorController::class, 'index'])->name('visitors');
        Route::get('/seo', [SeoController::class, 'index'])->name('seo');
        Route::resource('cases', CaseController::class)->except('show');
        Route::get('/appearance', [AppearanceController::class, 'edit'])->name('appearance');
        Route::put('/appearance', [AppearanceController::class, 'update'])->name('appearance.update');
        Route::post('/appearance/preview', [AppearanceController::class, 'preview'])->name('appearance.preview');
        Route::post('/appearance/reset', [AppearanceController::class, 'reset'])->name('appearance.reset');
        Route::post('/appearance/restore/{index}', [AppearanceController::class, 'restore'])->whereNumber('index')->name('appearance.restore');
        Route::post('/google-sync', [ContentController::class, 'syncGoogle'])->name('google-sync');
        Route::resource('articles', ArticleController::class)->except('show');
        Route::get('/gallery', [GalleryController::class, 'index'])->name('gallery.index');
        Route::post('/gallery', [GalleryController::class, 'store'])->name('gallery.store');
        Route::put('/gallery/{photo}', [GalleryController::class, 'update'])->name('gallery.update');
        Route::delete('/gallery/{photo}', [GalleryController::class, 'destroy'])->name('gallery.destroy');
    });

    // Branches (admin)
    Route::middleware('permission:branches.manage')->group(function () {
        Route::resource('branches', BranchController::class)->except(['show', 'destroy']);
    });

    // Audit log (admin)
    Route::get('/audit-log', [AuditLogController::class, 'index'])->middleware('permission:audit.view')->name('audit.index');

    // Adding a service from inside a bill (anyone who can bill; the full catalogue stays admin-only)
    Route::post('/services/quick', [ServiceController::class, 'quickStore'])->middleware('permission:invoices.create')->name('services.quick-store');

    // Doctor working hours, breaks and leave (admin)
    Route::middleware('permission:schedules.manage')->group(function () {
        Route::get('/doctors/{doctor}/schedule', [DoctorScheduleController::class, 'show'])->name('doctors.schedule');
        Route::put('/doctors/{doctor}/schedule', [DoctorScheduleController::class, 'update'])->name('doctors.schedule.update');
        Route::post('/doctors/{doctor}/time-offs', [DoctorScheduleController::class, 'storeTimeOff'])->name('doctors.time-offs.store');
        Route::delete('/doctor-time-offs/{timeOff}', [DoctorScheduleController::class, 'destroyTimeOff'])->name('doctors.time-offs.destroy');
    });

    // Masters (admin only via masters.manage)
    Route::middleware('permission:masters.manage')->group(function () {
        Route::resource('departments', DepartmentController::class)->except('show');
        Route::resource('doctors', DoctorController::class)->except('show');
        Route::resource('services', ServiceController::class)->except('show');
    });

    // Admin only
    Route::middleware('role:admin')->group(function () {
        Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');

        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::patch('/users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
    });
});

// Feature modules keep their routes in routes/modules/*.php so they never have to edit this file.
foreach (glob(__DIR__.'/modules/*.php') ?: [] as $moduleRoutes) {
    require $moduleRoutes;
}

require __DIR__.'/auth.php';
