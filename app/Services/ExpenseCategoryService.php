<?php

namespace App\Services;

use App\Models\ExpenseCategory;
use App\Support\CurrentBranch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExpenseCategoryService
{
    /**
     * Supplies bought and used WITHOUT going through stock. Stock that is tracked in Inventory reaches the profit and loss on its own
     * ("Inventory cost") when it is used, so recording the same purchase here would count it twice: the expense form warns about it.
     */
    public const CLINICAL_SUPPLIES = 'Clinical supplies (not tracked in stock)';

    /** @var list<string> the starting categories every clinic gets */
    public const DEFAULTS = [
        'Rent', 'Electricity', 'Internet', 'Staff-related', self::CLINICAL_SUPPLIES, 'Equipment maintenance', 'Marketing', 'Office', 'Other operating',
    ];

    public static function clinicalSuppliesSlug(): string
    {
        return Str::slug(self::CLINICAL_SUPPLIES);
    }

    /**
     * Idempotent: adds only the defaults the clinic does not have yet (matched by slug), so running it twice, or after a
     * clinic renamed or deactivated one, never duplicates or revives anything it changed. Uses the query builder so it
     * works from a migration or the console without any signed-in user.
     */
    public function seedDefaults(int $organizationId): int
    {
        $existing = DB::table('expense_categories')->where('organization_id', $organizationId)->pluck('slug')->all();
        $now = now();
        $added = 0;
        foreach (self::DEFAULTS as $name) {
            $slug = Str::slug($name);
            if (in_array($slug, $existing, true)) {
                continue;
            }
            DB::table('expense_categories')->insert([
                'organization_id' => $organizationId, 'name' => $name, 'slug' => $slug, 'is_active' => true, 'is_default' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $added++;
        }

        return $added;
    }

    /** A clinic created after the migration has no categories yet: give it the defaults the first time it needs them. */
    public function ensureDefaultsForCurrentOrganization(): void
    {
        $org = app(CurrentBranch::class)->organizationWriteId();
        if ($org !== null && ! ExpenseCategory::query()->exists()) {
            $this->seedDefaults($org);
        }
    }

    /** @param  array{name: string, description?: ?string}  $data */
    public function create(array $data): ExpenseCategory
    {
        return ExpenseCategory::create(['name' => trim($data['name']), 'slug' => Str::slug($data['name']), 'description' => $data['description'] ?? null, 'is_active' => true]);
    }

    /** @param  array{name: string, description?: ?string}  $data */
    public function update(ExpenseCategory $category, array $data): ExpenseCategory
    {
        $category->update(['name' => trim($data['name']), 'slug' => Str::slug($data['name']), 'description' => $data['description'] ?? null]);

        return $category;
    }

    public function setActive(ExpenseCategory $category, bool $active): ExpenseCategory
    {
        $category->update(['is_active' => $active]);

        return $category;
    }
}
