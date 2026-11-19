<?php

namespace App\Providers;

use App\Models\Appointment;
use App\Models\Attendance;
use App\Models\EmiPlan;
use App\Models\Enquiry;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SalaryPayment;
use App\Services\WebsiteContent;
use App\Support\CurrentBranch;
use App\Support\TenantHost;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request (and per test): which branch the signed-in person is working in.
        $this->app->scoped(CurrentBranch::class);

        // Applies a specialty's starter departments, services and categories when a clinic is created or set up (overrides the no-op default).
        $this->app->bind(\App\Contracts\AppliesSpecialtyPresets::class, \App\Services\SpecialtyPresetApplier::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Short, stable names for audited records in activity_logs (not enforced, so other morph types such as
        // spatie's keep using class names).
        // One staff password rule everywhere (same as the patient portal): 8+ characters with letters and numbers.
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // The platform owner (not a clinic admin) manages customers.
        Gate::define('platform', fn ($user) => (bool) $user->is_super_admin);

        // The website's booking form is public: a few tries a minute and a day per visitor keeps robots from filling the diary.
        RateLimiter::for('website-booking', fn (Request $request) => [Limit::perMinute(5)->by($request->ip()), Limit::perDay(40)->by($request->ip())]);

        // When someone last signed in: shown to you on the Customers page.
        Event::listen(Login::class, function (Login $e) {
            if (! (request()->hasSession() && request()->session()->has('impersonator_id'))) {   // helping a clinic is not the clinic signing in
                $e->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
        $this->app->singleton(TenantHost::class);
        // A fresh WebsiteContent for each page (it remembers its queries for the length of one page only).
        View::composer(['website.home', 'website.about', 'website.treatments', 'website.treatment', 'website.doctors', 'website.gallery', 'website.contact', 'website.location', 'website.book', 'website.doctor', 'website.technology', 'website.resources', 'website.blog', 'website.article', 'website.privacy'], function ($view) {
            $site = $view->getData()['site'] ?? app(WebsiteContent::class);
            $view->with(['site' => $site, 'clinic' => $site->name(), 'cards' => $site->branchCards(), 'phone' => $site->phone(), 'phoneDigits' => preg_replace('/\D+/', '', (string) $site->phone()), 'wa' => $site->whatsapp()]);
        });

        Relation::morphMap([
            'invoice' => Invoice::class,
            'payment' => Payment::class,
            'emi_plan' => EmiPlan::class,
            'attendance' => Attendance::class,
            'salary_payment' => SalaryPayment::class,
            'appointment' => Appointment::class,
            'enquiry' => Enquiry::class,
        ] + (array) config('audit.morph', []));
    }
}
