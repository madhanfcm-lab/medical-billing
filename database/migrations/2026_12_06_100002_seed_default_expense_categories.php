<?php

use App\Services\ExpenseCategoryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Gives every existing clinic the default categories (idempotent: never duplicates, never resurrects a renamed one). */
    public function up(): void
    {
        foreach (DB::table('organizations')->pluck('id') as $organizationId) {
            app(ExpenseCategoryService::class)->seedDefaults((int) $organizationId);
        }
    }

    public function down(): void
    {
        // nothing to undo: the categories table is dropped by the previous migration
    }
};
