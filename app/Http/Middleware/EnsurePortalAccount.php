<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Support\TenantHost;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every patient-portal page: the account must still be switched on, its patient must still exist and the clinic must still be
 * active, otherwise the patient is signed out. A first sign-in (with a password the clinic generated) must choose a new password.
 */
class EnsurePortalAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $viewer = $request->session()->has('portal_viewer') && Auth::guard('web')->check();   // staff looking as the patient
        $account = Auth::guard('patient')->user();
        $patient = $account?->patient;
        $org = $patient ? Organization::query()->find($patient->organization_id) : null;

        if (! $account || (! $viewer && ! $account->is_active) || ! $patient || ($org && ! $org->is_active)) {
            $request->session()->forget('portal_viewer');
            Auth::guard('patient')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('portal.login')->withErrors(['uhid' => 'Your portal access is switched off. Please contact the clinic.']);
        }

        // a patient of one clinic browsing another clinic's address: sign them out of the portal and send them to that clinic's login
        $host = app(TenantHost::class)->organization();
        if ($host && ! $viewer && $patient->organization_id !== $host->id) {
            Auth::guard('patient')->logout();
            $request->session()->regenerateToken();

            return redirect()->route('portal.login');
        }

        if (! $viewer && $account->must_change_password && ! $request->routeIs('portal.password*', 'portal.logout')) {
            return redirect()->route('portal.password')->with('info', __('Please choose your own password to continue.'));
        }

        return $next($request);
    }
}
