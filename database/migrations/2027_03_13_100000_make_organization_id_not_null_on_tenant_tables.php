<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Twenty clinic tables had an organization_id that could be NULL. A row with no clinic is invisible to every clinic's
 * scoped queries and, if a global scope ever went missing, could show up for the wrong people: it is exactly the row a
 * tenant-isolation bug would orphan or leak. This makes the column NOT NULL, so the database itself refuses such a row.
 *
 * These are the same twenty tables that got their foreign key in 2027_03_12_100000. They already hold no NULL rows on a
 * correctly working system (every one is stamped by BelongsToOrganization, BelongsToBranch or IsPatientRecord).
 *
 * Safe by design: before touching a table it counts NULL rows; if any exist the migration stops with an exception
 * naming the table and the count and changes NOTHING (it never deletes or invents a clinic for such a row: that is a
 * decision for a person). A column that is already NOT NULL, or a table that does not exist, is skipped, so it can be
 * run repeatedly. The column type stays unsigned bigint, so the foreign key keeps working.
 *
 * Not in this list on purpose: tables where NULL has a meaning (for example users.organization_id is NULL for the
 * platform owner, who belongs to no clinic) or that were not asked for here. See the README, section F.
 */
return new class extends Migration
{
    public const TABLES = [
        'doctor_schedules', 'doctor_time_offs', 'inventory_batches', 'inventory_categories', 'inventory_items',
        'inventory_movements', 'inventory_purchase_returns', 'inventory_purchases', 'inventory_stocks',
        'inventory_suppliers', 'inventory_transfers', 'patient_clinical_notes', 'patient_conditions',
        'patient_documents', 'patient_medical_profiles', 'patient_medications', 'patient_prescriptions',
        'therapy_plans', 'therapy_sessions', 'visit_consultations',
    ];

    public function up(): void
    {
        $todo = [];
        foreach (self::TABLES as $table) {
            if (! $this->isNullable($table)) {
                continue;
            }
            $nulls = DB::table($table)->whereNull('organization_id')->count();
            if ($nulls > 0) {
                throw new RuntimeException("Cannot make organization_id NOT NULL: table {$table} has {$nulls} row(s) with no organization. Decide what clinic they belong to (or remove them) and run the migration again. No data was changed.");
            }
            $todo[] = $table;
        }

        foreach ($todo as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('organization_id')->nullable(false)->change();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'organization_id') && ! $this->isNullable($table)) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->unsignedBigInteger('organization_id')->nullable()->change();
                });
            }
        }
    }

    /** True only when the table and column exist and the column currently accepts NULL. */
    private function isNullable(string $table): bool
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'organization_id')) {
            return false;
        }
        foreach (Schema::getColumns($table) as $column) {
            if ($column['name'] === 'organization_id') {
                return (bool) $column['nullable'];
            }
        }

        return false;
    }
};
