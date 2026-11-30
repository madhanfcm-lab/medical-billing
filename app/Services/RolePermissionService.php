<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\OrganizationRolePermission;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Per-clinic role access. The shared role (and its default permissions) is never edited: each clinic stores only its DIFFERENCES from that default, and
 * those differences are applied when a person of that clinic is authorized (User::hasPermissionTo). So:
 *   - another clinic's changes can never reach this clinic, and no clinic can change the shared defaults;
 *   - the admin role is never affected (an admin cannot lock themselves out);
 *   - permissions that control logins, settings, branches and API access can never be handed to another role;
 *   - "no row" means the shared default, so nothing changes for a clinic until its admin changes something.
 */
class RolePermissionService
{
    /** @var array<string, array<string, bool>> "org|role" => permission => granted, loaded once per request */
    private array $cache = [];

    /** Roles an admin may adjust. */
    public function adjustableRoles(): array
    {
        return array_values(array_filter(array_map(fn (Role $r) => $r->value, Role::cases()), fn ($r) => $r !== Role::Admin->value));
    }

    /** @return list<string> */
    public function delegable(): array
    {
        $all = collect((array) config('permission_catalog.groups'))->flatMap(fn ($g) => array_keys($g))->all();

        return array_values(array_diff($all, (array) config('permission_catalog.admin_only')));
    }

    /** Used while authorizing. Returns true/false when this clinic changed the permission for the person's role, null when the shared default applies. */
    public function decide(User $user, string $permission): ?bool
    {
        if ($user->organization_id === null || ! in_array($permission, $this->delegable(), true)) {
            return null;
        }
        $roles = $user->roles->pluck('name');
        if ($roles->count() !== 1 || $roles->first() === Role::Admin->value) {
            return null;   // overrides are defined per single role; admin is never touched
        }

        return $this->overrides((int) $user->organization_id, (string) $roles->first())[$permission] ?? null;
    }

    /** @return array<string, bool> permission => granted */
    public function overrides(int $organizationId, string $role): array
    {
        $key = $organizationId.'|'.$role;

        return $this->cache[$key] ??= OrganizationRolePermission::query()->where('organization_id', $organizationId)->where('role', $role)->pluck('granted', 'permission')
            ->map(fn ($g) => (bool) $g)->all();
    }

    /** The shared default permissions of a role. @return list<string> */
    public function defaults(string $role): array
    {
        $r = SpatieRole::query()->where('name', $role)->where('guard_name', 'web')->first();

        return $r ? $r->permissions()->pluck('name')->all() : [];
    }

    /** What this clinic's role can do now: the default with this clinic's differences applied. @return list<string> */
    public function effective(int $organizationId, string $role): array
    {
        $set = array_flip($this->defaults($role));
        foreach ($this->overrides($organizationId, $role) as $permission => $granted) {
            if ($granted) {
                $set[$permission] = true;
            } else {
                unset($set[$permission]);
            }
        }

        return array_keys($set);
    }

    /**
     * Save the complete set of permissions this clinic wants for a role. Only the differences from the shared default are stored.
     *
     * @param  list<string>  $wanted
     * @return list<string> permissions that were added because an action needs its "view"
     */
    public function save(int $organizationId, string $role, array $wanted): array
    {
        if (! in_array($role, $this->adjustableRoles(), true)) {
            throw ValidationException::withMessages(['role' => __('That role cannot be changed.')]);
        }
        $delegable = $this->delegable();
        $wanted = array_values(array_unique(array_intersect($wanted, $delegable)));

        // an action never comes without the screen that shows it
        $added = [];
        $needs = (array) config('permission_catalog.needs');   // (not config('...needs.'.$p): permission names contain dots)
        foreach ($wanted as $p) {
            $need = $needs[$p] ?? null;
            if ($need !== null && ! in_array($need, $wanted, true) && in_array($need, $delegable, true)) {
                $wanted[] = $need;
                $added[] = $need;
            }
        }

        $defaults = array_values(array_intersect($this->defaults($role), $delegable));
        $before = $this->effective($organizationId, $role);

        DB::transaction(function () use ($organizationId, $role, $wanted, $defaults, $delegable) {
            OrganizationRolePermission::query()->where('organization_id', $organizationId)->where('role', $role)->delete();
            $rows = [];
            foreach ($delegable as $p) {
                $has = in_array($p, $wanted, true);
                if ($has !== in_array($p, $defaults, true)) {
                    $rows[] = ['organization_id' => $organizationId, 'role' => $role, 'permission' => $p, 'granted' => $has, 'updated_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()];
                }
            }
            if ($rows !== []) {
                OrganizationRolePermission::query()->insert($rows);
            }
        });
        unset($this->cache[$organizationId.'|'.$role]);

        $after = $this->effective($organizationId, $role);
        $this->audit($organizationId, $role, 'role access changed', ['removed' => array_values(array_diff($before, $after)), 'added' => array_values(array_diff($after, $before))]);

        return array_values(array_unique($added));
    }

    /** Back to the shared default for this clinic. */
    public function reset(int $organizationId, string $role): void
    {
        if (! in_array($role, $this->adjustableRoles(), true)) {
            throw ValidationException::withMessages(['role' => __('That role cannot be changed.')]);
        }
        $before = $this->effective($organizationId, $role);
        OrganizationRolePermission::query()->where('organization_id', $organizationId)->where('role', $role)->delete();
        unset($this->cache[$organizationId.'|'.$role]);
        $after = $this->effective($organizationId, $role);
        $this->audit($organizationId, $role, 'role access reset', ['removed' => array_values(array_diff($before, $after)), 'added' => array_values(array_diff($after, $before))]);
    }

    private function audit(int $organizationId, string $role, string $event, array $changes): void
    {
        ActivityLog::create([
            'user_id' => Auth::id(), 'event' => $event, 'subject_type' => 'role_access', 'subject_id' => $organizationId, 'subject_label' => mb_substr($role, 0, 150),
            'description' => "Role access {$role} {$event}", 'old_values' => null, 'new_values' => $changes,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
            'impersonated_by' => request()->hasSession() ? request()->session()->get('impersonator_id') : null,
            'created_at' => now(), 'organization_id' => $organizationId,
        ]);
    }
}
