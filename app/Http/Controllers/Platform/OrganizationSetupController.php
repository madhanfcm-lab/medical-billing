<?php

namespace App\Http\Controllers\Platform;

use App\Enums\Specialty;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\SetupOrganizationRequest;
use App\Models\Organization;
use App\Services\OrganizationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** "Set up this clinic": the placeholder organization becomes a real clinic (name, specialty, branch, first admin). */
class OrganizationSetupController extends Controller
{
    public function create(Organization $organization): View|RedirectResponse
    {
        abort_unless(auth()->user()->can('platform'), 403);
        if (! $organization->isPlaceholder()) {
            return redirect()->route('platform.organizations.edit', $organization)->with('error', __('This clinic is already set up.'));
        }

        return view('platform.setup', ['organization' => $organization, 'specialties' => Specialty::options()]);
    }

    public function store(SetupOrganizationRequest $request, Organization $organization, OrganizationService $organizations): RedirectResponse
    {
        $password = $request->filled('password') ? $request->input('password') : $organizations->temporaryPassword();
        $done = $organizations->setUp($organization, $request->safe()->except(['password', 'specialty']) + ['password' => $password], Specialty::from($request->input('specialty')));

        return redirect()->route('platform.organizations.edit', $done['organization'])
            ->with('success', "{$done['organization']->name} is set up.")
            ->with('handover', ['email' => $done['admin']->email, 'password' => $password, 'clinic' => $done['organization']->name, 'name' => $done['admin']->name]);
    }
}
