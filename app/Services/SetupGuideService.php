<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\Investigation;
use App\Models\InventoryCategory;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;

/**
 * The first-run "Setup guide" checklist for a clinic admin. Every tick comes from real data (never a stored flag), and every
 * item links to the real screen. Rows are read through the tenant-scoped models, so it only ever sees the signed-in clinic.
 */
class SetupGuideService
{
    /**
     * Null when the guide must not be shown: not a clinic admin, a platform owner, a placeholder / unknown clinic, or setup complete.
     *
     * @return array{items: list<array{key: string, label: string, hint: string, url: string, icon: string, done: bool}>, done: int, total: int}|null
     */
    public function forUser(?User $user): ?array
    {
        if ($user === null || $user->belongsToNoOrganization() || ! $user->hasRole(Role::Admin->value) || $user->organization_id === null) {
            return null;
        }
        $organization = Organization::query()->find($user->organization_id);
        if ($organization === null || $organization->isPlaceholder()) {
            return null;
        }

        $items = $this->items();
        $done = count(array_filter($items, fn (array $i) => $i['done']));

        return $done === count($items) ? null : ['items' => $items, 'done' => $done, 'total' => count($items)];
    }

    public const SKIPPED_SETTING = 'setup_guide_skipped';

    /** @return list<string> the optional steps an admin may mark "not needed" */
    public function skippableKeys(): array
    {
        return ['specialties', 'doctor_logins', 'staff', 'medicines', 'pharmacy', 'tests'];
    }

    /** @return list<string> */
    private function skipped(): array
    {
        return array_values(array_intersect($this->skippableKeys(), array_filter(explode(',', (string) Setting::get(self::SKIPPED_SETTING, '')))));
    }

    /** Mark an optional step "not needed" for this clinic. */
    public function skip(string $key): void
    {
        if (in_array($key, $this->skippableKeys(), true)) {
            Setting::setMany([self::SKIPPED_SETTING => implode(',', array_unique([...$this->skipped(), $key]))]);
        }
    }

    /** @return list<array{key: string, label: string, hint: string, url: string, icon: string, done: bool, optional: bool}> */
    public function items(): array
    {
        $item = fn (string $key, string $label, string $hint, string $route, string $icon, bool $done) => ['key' => $key, 'label' => $label, 'hint' => $hint, 'url' => route($route), 'icon' => $icon, 'done' => $done, 'optional' => false];
        // An optional step is done when the clinic did it, or told us it does not need it. Nothing here is ever required for the clinic to work.
        $skipped = $this->skipped();
        $optional = fn (string $key, string $label, string $hint, string $route, string $icon, bool $done) => ['key' => $key, 'label' => $label, 'hint' => $hint, 'url' => route($route), 'icon' => $icon, 'done' => $done || in_array($key, $skipped, true), 'optional' => true];

        return [
            $item('branch', 'Branch details', 'Add the address and phone of your branch so they print on bills.', 'branches.index', 'bi-geo-alt',
                Branch::query()->whereNotNull('address')->where('address', '!=', '')->whereNotNull('phone')->where('phone', '!=', '')->exists()),
            $item('doctors', 'Doctors', 'Add the doctors who see patients, with their consultation fees.', 'doctors.index', 'bi-person-badge', Doctor::query()->exists()),
            $item('employees', 'Employees', 'Add your staff for attendance and payroll.', 'employees.index', 'bi-people', Employee::query()->exists()),
            $item('services', 'Services and fees', 'Check the starting services and set your own fees.', 'services.index', 'bi-card-checklist',
                Service::query()->where('name', '!=', Service::CONSULTATION_NAME)->where('default_price', '>', 0)->exists()),
            $item('inventory', 'Inventory categories', 'Group your stock so purchases and usage are easy to follow.', 'inventory.categories.index', 'bi-box-seam', InventoryCategory::query()->exists()),
            $item('billing', 'Billing settings', 'Enter the clinic address, phone and (if registered) GSTIN printed on every bill.', 'settings.edit', 'bi-receipt',
                filled(Setting::get('hospital_address')) && filled(Setting::get('hospital_phone'))),
            $optional('specialties', 'Your specialties', 'Tell us which kinds of patients you treat so the right consultation forms and starter services appear.', 'specialties.index', 'bi-heart-pulse',
                app(SpecialtyService::class)->stateOf(Setting::organizationId()) === 'confirmed'),
            $optional('doctor_logins', 'Doctor logins', 'Give each doctor a login so they can open their own consultations and prescribe.', 'doctors.index', 'bi-key',
                Doctor::query()->exists() && ! Doctor::query()->where('is_active', true)->whereNull('user_id')->exists()),
            $optional('staff', 'Staff logins', 'Add logins for your receptionist, pharmacist or lab technician and choose what each may do.', 'users.index', 'bi-person-lock',
                User::role([Role::Receptionist->value, Role::Pharmacist->value, Role::LabTechnician->value])->exists()),
            $optional('medicines', 'Medicine list', 'Add the medicines your doctors prescribe so they can pick them in two taps.', 'medicines.index', 'bi-capsule', Medicine::query()->exists()),
            $optional('pharmacy', 'Pharmacy', 'Decide whether you dispense medicines from your own stock. Switch it on only if you do.', 'inventory.settings.edit', 'bi-capsule-pill',
                array_key_exists('pharmacy_enabled', Setting::cached())),
            $optional('tests', 'Test list', 'Add the lab and imaging tests you request or perform, with their prices.', 'investigations.catalogue.index', 'bi-clipboard2-pulse', Investigation::query()->exists()),
        ];
    }
}
