<?php

namespace App\Http\Middleware;

use App\Services\PharmacyService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pharmacy dispensing is optional per clinic. When it is off, its pages answer 404 as if they did not exist; prescribing is unaffected. */
class EnsurePharmacyEnabled
{
    public function __construct(private readonly PharmacyService $pharmacy) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->pharmacy->enabled(), 404);

        return $next($request);
    }
}
