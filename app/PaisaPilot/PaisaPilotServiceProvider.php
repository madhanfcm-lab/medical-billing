<?php

namespace App\PaisaPilot;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Everything Paisa Pilot adds to this application is registered here, and nowhere else. */
class PaisaPilotServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(database_path('migrations/paisapilot'));
        Route::prefix('api/pp/v1')->group(__DIR__.'/routes.php');

        // A failed query carries its values (amounts, names, hashes) in the message: log only that it failed.
        $this->app->make(ExceptionHandler::class)->reportable(function (QueryException $e) {
            if (request()->is('api/pp/*')) {
                Log::error('Paisa Pilot query failed.', ['sqlstate' => $e->getCode()]);

                return false;
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([PruneCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            if (config('paisapilot.enabled')) {
                $schedule->command(PruneCommand::class)->daily();
            }
        });
    }
}
