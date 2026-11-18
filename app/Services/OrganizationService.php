<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\Specialty;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\PlatformActivity;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Creates a new customer (clinic) with everything it needs to start: a branch, an admin login and its settings. */
class OrganizationService
{
    /**
     * @param  array{clinic_name: string, admin_name: string, email: string, phone?: ?string, password: string}  $data
     * @return array{organization: Organization, admin: User}
     */
    public function create(array $data, int $maxBranches, ?int $trialDays = null, ?string $subdomain = null, bool $emailVerified = true, ?Specialty $specialty = null): array
    {
        return DB::transaction(function () use ($data, $maxBranches, $trialDays, $subdomain, $emailVerified, $specialty) {
            $org = Organization::create([
                'name' => $data['clinic_name'], 'max_branches' => max(1, $maxBranches), 'is_active' => true,
                'trial_ends_at' => $trialDays ? today()->addDays($trialDays) : null,
                'subdomain' => $subdomain ?: (config('clinic.base_domain') || config('clinic.path_sites') ? $this->freeSubdomain($data['clinic_name']) : null),
            ]);

            $branch = new Branch(['name' => 'Main Branch', 'code' => 'MAIN', 'is_active' => true]);
            $branch->organization_id = $org->id;
            $branch->save();

            $admin = new User(['name' => $data['admin_name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'password' => $data['password'], 'is_active' => true]);
            $admin->organization_id = $org->id;
            $admin->email_verified_at = $emailVerified ? now() : null;
            $admin->save();
            $admin->assignRole(Role::Admin->value);
            $admin->branches()->attach($branch->id);

            Setting::setMany(['hospital_name' => $data['clinic_name'], 'hospital_phone' => $data['phone'] ?? null], $org->id);

            // A specialty chosen up front is confirmed straight away and its presets applied; none chosen = "unconfigured"
            // (the shared core plus the legacy modules until a super admin decides, PLAN 5.1).
            if ($specialty) {
                app(SpecialtyService::class)->assign($org, $specialty, 'create');
            }

            return ['organization' => $org, 'admin' => $admin];
        });
    }

    /**
     * "Set up this clinic": turns the untouched placeholder organization into a real clinic. Renames it, fills in its
     * branch, creates its first clinic admin, confirms the specialty (presets applied through the contract) and marks it
     * configured. Refused once the organization is no longer a pristine placeholder.
     *
     * @param  array{clinic_name: string, admin_name: string, email: string, phone?: ?string, password: string, branch_name: string, branch_address?: ?string, branch_phone?: ?string, branch_email?: ?string}  $data
     * @return array{organization: Organization, admin: User}
     */
    public function setUp(Organization $organization, array $data, Specialty $specialty): array
    {
        return DB::transaction(function () use ($organization, $data, $specialty) {
            $org = Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            if (! $org->isPlaceholder()) {
                throw ValidationException::withMessages(['clinic_name' => __('This clinic is already set up.')]);
            }

            $org->update(['name' => $data['clinic_name']]);

            $branch = $org->branches()->orderBy('id')->firstOrFail();
            $branch->forceFill(['name' => $data['branch_name'], 'address' => $data['branch_address'] ?? null, 'phone' => $data['branch_phone'] ?? null, 'email' => $data['branch_email'] ?? null])->save();

            $admin = new User(['name' => $data['admin_name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'password' => $data['password'], 'is_active' => true]);
            $admin->organization_id = $org->id;
            $admin->email_verified_at = now();
            $admin->save();
            $admin->assignRole(Role::Admin->value);
            $admin->branches()->attach($branch->id);

            Setting::setMany([
                'hospital_name' => $data['clinic_name'], 'hospital_phone' => $data['branch_phone'] ?? $data['phone'] ?? null,
                'hospital_address' => $data['branch_address'] ?? null, 'hospital_email' => $data['branch_email'] ?? null,
            ], $org->id);

            app(SpecialtyService::class)->assign($org, $specialty, 'setup');

            $org->forceFill(['setup_state' => 'configured'])->save();
            PlatformActivity::record('setup', "Set up {$org->name} as ".$specialty->label(), $org, ['setup_state' => 'placeholder'], ['setup_state' => 'configured', 'specialty' => $specialty->value]);

            return ['organization' => $org, 'admin' => $admin];
        });
    }

    /** clinic-name -> a free web address such as "smile-dental", "smile-dental-2"… */
    public function freeSubdomain(string $name): string
    {
        $base = Str::slug($name) ?: 'clinic';
        $base = trim(Str::limit(preg_replace('/[^a-z0-9-]/', '', $base), 30, ''), '-');
        $base = in_array($base, Organization::RESERVED_SUBDOMAINS, true) || $base === '' ? "{$base}-clinic" : $base;

        $candidate = $base;
        for ($i = 2; Organization::query()->where('subdomain', $candidate)->exists(); $i++) {
            $candidate = $base.'-'.$i;
        }

        return $candidate;
    }

    /** The clinic's first admin (the person to hand the login to). */
    public function owner(Organization $org): ?User
    {
        return $org->users()->whereHas('roles', fn ($q) => $q->where('name', Role::Admin->value))->orderBy('id')->first();
    }

    /** A password that is easy to read out over the phone: no look-alike characters. */
    public function temporaryPassword(): string
    {
        return Str::password(10, letters: true, numbers: true, symbols: false, spaces: false).random_int(10, 99);
    }
}
