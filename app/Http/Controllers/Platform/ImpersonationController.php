<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\PlatformActivity;
use App\Models\User;
use App\Services\OrganizationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * "Sign in as this clinic", for support: the platform owner works inside a clinic as its admin, with a banner at the
 * top, and the clinic's own audit trail marks everything done this way. Both ends are recorded.
 */
class ImpersonationController extends Controller
{
    public function start(Request $request, Organization $organization, OrganizationService $organizations): RedirectResponse
    {
        abort_unless($request->user()->can('platform'), 403);
        abort_if($request->session()->has('impersonator_id'), 403, 'Return to the platform first.');
        abort_unless($organization->is_active, 403, 'This clinic is suspended. Re-activate it first.');

        $admin = $organizations->owner($organization);
        abort_unless($admin && $admin->is_active, 404, 'This clinic has no active admin login to sign in as.');

        PlatformActivity::record('impersonation_started', "Signed in as {$admin->email} to help {$organization->name}", $organization);
        $request->session()->put('impersonator_id', $request->user()->id);
        Auth::guard('web')->login($admin);
        $request->session()->regenerate();
        $request->session()->forget('password_hash_web');   // belonged to the previous person; stored afresh for the new one

        return redirect()->route('dashboard');
    }

    public function stop(Request $request): RedirectResponse
    {
        $ownerId = $request->session()->get('impersonator_id');
        abort_unless($ownerId, 403);

        $owner = User::withoutGlobalScopes()->where('is_super_admin', true)->findOrFail($ownerId);
        $clinic = Organization::find($request->user()->organization_id);

        Auth::guard('web')->login($owner);
        $request->session()->regenerate();
        $request->session()->forget('password_hash_web');   // belonged to the previous person; stored afresh for the new one
        $request->session()->forget('impersonator_id');
        PlatformActivity::record('impersonation_ended', 'Left '.($clinic?->name ?? 'the clinic'), $clinic);

        return redirect()->route('platform.organizations.index');
    }
}
