<?php

use App\Providers\ApiServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\SpecialtyServiceProvider;

return [
    AppServiceProvider::class,
    ApiServiceProvider::class,
    SpecialtyServiceProvider::class,
    App\PaisaPilot\PaisaPilotServiceProvider::class,
];
