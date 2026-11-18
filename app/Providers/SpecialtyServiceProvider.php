<?php

namespace App\Providers;

use App\Contracts\AppliesSpecialtyPresets;
use App\Services\NoSpecialtyPresets;
use App\Services\SpecialtyService;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

/**
 * Specialty gating for views: @specialty('dental') ... @endspecialty (and @unlessspecialty). Also provides the default
 * (do-nothing) binding of the preset contract; wave B rebinds it to App\Services\SpecialtyPresetApplier.
 *
 * Needs one line in bootstrap/providers.php (added by the integrator). Nothing in the application depends on the
 * directive being registered: the Dental button and the menu call the service directly.
 */
class SpecialtyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bindIf(AppliesSpecialtyPresets::class, NoSpecialtyPresets::class);
    }

    public function boot(): void
    {
        Blade::if('specialty', fn (string $specialty) => app(SpecialtyService::class)->allowsCurrent($specialty));
    }
}
