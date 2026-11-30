<?php

namespace App\Providers;

use App\Models\Appointment;
use App\Models\Attendance;
use App\Models\EmiPlan;
use App\Models\Enquiry;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SalaryPayment;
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

        // One per request (and per test): this clinic's adjustments to the shared roles, loaded once and applied in User::hasPermissionTo.
        $this->app->scoped(\App\Services\RolePermissionService::class);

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


        // When someone last signed in: shown to you on the Customers page.
        Event::listen(Login::class, function (Login $e) {
            if (! (request()->hasSession() && request()->session()->has('impersonator_id'))) {   // helping a clinic is not the clinic signing in
                $e->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
        $this->app->singleton(TenantHost::class);
        // The website's demonstration checkout. Swap this one binding for a real gateway class later.
        $this->app->bind(\App\Marketing\Checkout\CheckoutGateway::class, \App\Marketing\Checkout\SimulatedGateway::class);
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
