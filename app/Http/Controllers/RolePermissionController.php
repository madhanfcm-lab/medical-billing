<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Services\RolePermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "Roles & access": what each role may do in THIS clinic. The shared defaults are never edited; only this clinic's differences are stored. Admin only. */
class RolePermissionController extends Controller
{
    public function __construct(private readonly RolePermissionService $roles) {}

    public function index(Request $request): View
    {
        $org = (int) $request->user()->organization_id;
        $adjustable = $this->roles->adjustableRoles();
        $role = in_array($request->query('role'), $adjustable, true) ? $request->query('role') : $adjustable[0];

        return view('settings.roles', [
            'roles' => collect($adjustable)->mapWithKeys(fn ($r) => [$r => Role::from($r)->label()])->all(),
            'role' => $role, 'groups' => config('permission_catalog.groups'), 'adminOnly' => config('permission_catalog.admin_only'), 'needs' => config('permission_catalog.needs'),
            'defaults' => $this->roles->defaults($role), 'effective' => $this->roles->effective($org, $role), 'changed' => count($this->roles->overrides($org, $role)),
            'users' => \App\Models\User::role($role)->where('organization_id', $org)->count(),
        ]);
    }

    public function update(Request $request, string $role): RedirectResponse
    {
        abort_unless(in_array($role, $this->roles->adjustableRoles(), true), 404);
        $data = $request->validate(['permissions' => ['nullable', 'array', 'max:200'], 'permissions.*' => ['string', 'max:100']]);
        $added = $this->roles->save((int) $request->user()->organization_id, $role, $data['permissions'] ?? []);

        return redirect()->route('roles.index', ['role' => $role])->with('success', __('Access for :v1 saved for this clinic.', ['v1' => Role::from($role)->label()])
            .($added ? ' '.__('Also added the matching "see" permission for: :v1.', ['v1' => implode(', ', $added)]) : ''));
    }

    public function reset(Request $request, string $role): RedirectResponse
    {
        abort_unless(in_array($role, $this->roles->adjustableRoles(), true), 404);
        $this->roles->reset((int) $request->user()->organization_id, $role);

        return redirect()->route('roles.index', ['role' => $role])->with('success', __('Access for :v1 is back to the standard setting.', ['v1' => Role::from($role)->label()]));
    }
}
