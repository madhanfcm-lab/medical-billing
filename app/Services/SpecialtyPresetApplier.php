<?php

namespace App\Services;

use App\Contracts\AppliesSpecialtyPresets;
use App\Enums\Specialty;
use App\Models\Organization;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seeds a clinic with the starting configuration of a specialty from config/specialty_presets/<specialty>.php:
 * departments, a service catalogue with editable fee defaults, inventory categories and expense categories.
 * It is configuration only: no patients, invoices, doctors or any other business record, ever.
 *
 * Guarantees (each one has a test):
 *  - idempotent: applying the same specialty again changes nothing (a per-clinic marker records what was applied, and rows are
 *    also matched by name, so a row the clinic renamed or removed is never added back and an edited row is never overwritten);
 *  - organization-scoped: every row is written with the given organization's id through plain queries, so it works from the
 *    console or the super admin's screen (no signed-in clinic needed) and can never land in another clinic;
 *  - never deletes, deactivates or updates an existing row.
 *
 * Bound to App\Contracts\AppliesSpecialtyPresets in AppServiceProvider::register (the integrator adds the binding).
 */
class SpecialtyPresetApplier implements AppliesSpecialtyPresets
{
    /** Settings key holding the JSON list of specialties whose presets this clinic has already received. */
    public const MARKER = 'specialty_presets_applied';

    public function __construct(private readonly ExpenseCategoryService $expenseCategories) {}

    public function apply(Organization $organization, Specialty $specialty): void
    {
        $this->applyAndReport($organization, $specialty);
    }

    /**
     * Same as apply(), and says what was added. $force re-runs a preset already marked as applied (it still only adds what is missing).
     *
     * @return array{departments: int, services: int, inventory_categories: int, expense_categories: int, skipped: bool}
     */
    public function applyAndReport(Organization $organization, Specialty $specialty, bool $force = false): array
    {
        $none = ['departments' => 0, 'services' => 0, 'inventory_categories' => 0, 'expense_categories' => 0, 'skipped' => false];
        $preset = config('specialty_presets.'.$specialty->value);
        if (! is_array($preset)) {
            return $none;
        }
        if (! $force && in_array($specialty->value, $this->applied($organization), true)) {
            return ['skipped' => true] + $none;
        }

        $report = DB::transaction(function () use ($organization, $preset) {
            return [
                'departments' => $this->departments($organization->id, (array) ($preset['departments'] ?? [])),
                'services' => $this->services($organization->id, (array) ($preset['services'] ?? [])),
                'inventory_categories' => $this->inventoryCategories($organization->id, (array) ($preset['inventory_categories'] ?? [])),
                'expense_categories' => $this->expenseCategoriesFor($organization->id, (array) ($preset['expense_categories'] ?? [])),
                'skipped' => false,
            ];
        });
        $this->markApplied($organization, $specialty);

        return $report;
    }

    /** The specialties whose presets this clinic has already received. @return list<string> */
    public function applied(Organization $organization): array
    {
        $raw = Setting::get(self::MARKER, null, $organization->id);
        $list = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    private function markApplied(Organization $organization, Specialty $specialty): void
    {
        $list = array_values(array_unique([...$this->applied($organization), $specialty->value]));
        Setting::setMany([self::MARKER => json_encode($list)], $organization->id);
    }

    /** @param  list<array{name: string, description?: string}>  $rows */
    private function departments(int $org, array $rows): int
    {
        $existing = $this->names('departments', $org);
        $now = now();
        $added = 0;
        foreach ($rows as $row) {
            if (in_array($this->key($row['name']), $existing, true)) {
                continue;
            }
            DB::table('departments')->insert([
                'organization_id' => $org, 'name' => $row['name'], 'description' => $row['description'] ?? null, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $existing[] = $this->key($row['name']);
            $added++;
        }

        return $added;
    }

    /** @param  list<array{name: string, category: string, fee: int|float}>  $rows */
    private function services(int $org, array $rows): int
    {
        $existing = $this->names('services', $org);   // by name in any category: a clinic that already has "Root canal treatment" keeps its own
        $now = now();
        $added = 0;
        foreach ($rows as $row) {
            if (in_array($this->key($row['name']), $existing, true)) {
                continue;
            }
            DB::table('services')->insert([
                'organization_id' => $org, 'name' => $row['name'], 'category' => $row['category'],
                'default_price' => number_format((float) $row['fee'], 2, '.', ''), 'gst_percent' => '0.00', 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $existing[] = $this->key($row['name']);
            $added++;
        }

        return $added;
    }

    /** @param  list<string>  $names */
    private function inventoryCategories(int $org, array $names): int
    {
        $existing = $this->names('inventory_categories', $org);
        $now = now();
        $added = 0;
        foreach ($names as $name) {
            if (in_array($this->key($name), $existing, true)) {
                continue;
            }
            DB::table('inventory_categories')->insert(['organization_id' => $org, 'name' => $name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            $existing[] = $this->key($name);
            $added++;
        }

        return $added;
    }

    /**
     * The clinic's standard categories come from ExpenseCategoryService::seedDefaults (it only adds the ones that are missing);
     * the specialty's own extra categories are added the same way, matched by slug so a renamed or deactivated one is left alone.
     *
     * @param  list<string>  $extras
     */
    private function expenseCategoriesFor(int $org, array $extras): int
    {
        $added = $this->expenseCategories->seedDefaults($org);
        $slugs = DB::table('expense_categories')->where('organization_id', $org)->pluck('slug')->all();
        $now = now();
        foreach ($extras as $name) {
            $slug = Str::slug($name);
            if (in_array($slug, $slugs, true)) {
                continue;
            }
            DB::table('expense_categories')->insert([
                'organization_id' => $org, 'name' => $name, 'slug' => $slug, 'is_active' => true, 'is_default' => false,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $slugs[] = $slug;
            $added++;
        }

        return $added;
    }

    /** Names already in the table for this clinic, including soft-deleted rows (a removed row is a decision), normalised. @return list<string> */
    private function names(string $table, int $org): array
    {
        return DB::table($table)->where('organization_id', $org)->pluck('name')->map(fn ($n) => $this->key((string) $n))->all();
    }

    private function key(string $name): string
    {
        return Str::lower(trim($name));
    }
}
