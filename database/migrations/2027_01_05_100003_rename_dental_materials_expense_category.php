<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD = 'Dental materials';

    private const OLD_SLUG = 'dental-materials';

    private const NEW = 'Clinical supplies (not tracked in stock)';

    private const NEW_SLUG = 'clinical-supplies-not-tracked-in-stock';

    /** Relabel the UNTOUCHED default only (exact old name and slug, still flagged as a default). Expenses keep their category id. Idempotent. */
    public function up(): void
    {
        $this->rename(self::OLD, self::OLD_SLUG, self::NEW, self::NEW_SLUG);
    }

    /** Back only where the name still equals the new one: a clinic's own later rename is left alone (ambiguous). */
    public function down(): void
    {
        $this->rename(self::NEW, self::NEW_SLUG, self::OLD, self::OLD_SLUG);
    }

    private function rename(string $from, string $fromSlug, string $to, string $toSlug): void
    {
        $rows = DB::table('expense_categories')->where('name', $from)->where('slug', $fromSlug)->where('is_default', true)->get(['id', 'organization_id']);
        foreach ($rows as $row) {
            $taken = DB::table('expense_categories')->where('organization_id', $row->organization_id)->where('slug', $toSlug)->exists();
            if ($taken) {
                continue;   // never create a duplicate slug
            }
            DB::table('expense_categories')->where('id', $row->id)->update(['name' => $to, 'slug' => $toSlug, 'updated_at' => now()]);
        }
    }
};
