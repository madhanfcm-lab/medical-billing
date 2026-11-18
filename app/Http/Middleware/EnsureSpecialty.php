<?php

namespace App\Http\Middleware;

use App\Enums\Specialty;
use App\Services\SpecialtyService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard for a specialty module: `EnsureSpecialty::class.':dental'` (used by class name, no alias needed).
 * A module that is not available for the signed-in person's clinic answers 404 (JSON envelope under /api), exactly as if
 * the URL did not exist. Place it after the staff stack (auth, branch) so the clinic is known.
 */
class EnsureSpecialty
{
    public function __construct(private readonly SpecialtyService $specialties) {}

    public function handle(Request $request, Closure $next, string $specialty): Response
    {
        $key = Specialty::tryFrom($specialty);
        abort_if($key === null, 404);
        abort_unless($this->specialties->allowsCurrent($key), 404);

        return $next($request);
    }
}
