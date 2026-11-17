<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Creates a new customer (clinic) with everything it needs to start: a branch, an admin login and its settings. */
class OrganizationService
{
    /**
     * @param  array{clinic_name: string, admin_name: string, email: string, phone?: ?string, password: string}  $data
     * @return array{organization: Organization, admin: User}
     */
    public function create(array $data, int $maxBranches, ?int $trialDays = null, ?string $subdomain = null, bool $emailVerified = true): array
    {
        return DB::transaction(function () use ($data, $maxBranches, $trialDays, $subdomain, $emailVerified) {
            $org = Organization::create([
                'name' => $data['clinic_name'], 'max_branches' => max(1, $maxBranches), 'is_active' => true,
                'trial_ends_at' => $trialDays ? today()->addDays($trialDays) : null,
                'subdomain' => $subdomain ?: (config('clinic.base_domain') ? $this->freeSubdomain($data['clinic_name']) : null),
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
