<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Twenty tenant tables carry an organization_id column that was created without a foreign key to organizations, so the
 * database could not stop a row pointing at a clinic that does not exist. This adds the missing constraints.
 *
 * ON DELETE RESTRICT, like the 30 existing foreign keys to organizations: nothing in the application deletes an
 * organization, and if someone ever tries, the database refuses while clinical, inventory or therapy rows still belong
 * to it instead of silently erasing (CASCADE) or orphaning (SET NULL) a clinic's records. The columns stay NULLABLE
 * on purpose (making them NOT NULL is a separate decision); a NULL organization_id is not an orphan and passes.
 *
 * Idempotent: a table that does not exist, or already has a foreign key on organization_id, is skipped. Before a
 * constraint is added the table is checked for orphans (organization_id set but not in organizations); if any exist
 * the migration stops with an exception naming the table and the count, and changes no data.
 *
 * SQLite cannot add a foreign key to an existing table, so on SQLite this does nothing (the SQLite test suite only
 * proves it runs). MySQL is the real target.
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
        if (! $this->supportsAddingForeignKeys()) {
            return;
        }

        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'organization_id') || $this->hasForeignKey($table)) {
                continue;
            }

            $orphans = DB::table($table)
                ->leftJoin('organizations', 'organizations.id', '=', "$table.organization_id")
                ->whereNotNull("$table.organization_id")
                ->whereNull('organizations.id')
                ->count();
            if ($orphans > 0) {
                throw new RuntimeException("Cannot add the organization foreign key: table {$table} has {$orphans} row(s) whose organization_id is not in organizations. No data was changed; fix those rows first.");
            }
        }

        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'organization_id') || $this->hasForeignKey($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (! $this->supportsAddingForeignKeys()) {
            return;
        }

        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && $this->hasForeignKey($table, $table.'_organization_id_foreign')) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropForeign($table.'_organization_id_foreign'));
            }
        }
    }

    private function supportsAddingForeignKeys(): bool
    {
        return Schema::getConnection()->getDriverName() !== 'sqlite';
    }

    /** Is there a foreign key on organization_id (optionally: with exactly this name)? */
    private function hasForeignKey(string $table, ?string $name = null): bool
    {
        foreach (Schema::getForeignKeys($table) as $fk) {
            if ($fk['columns'] === ['organization_id'] && ($name === null || $fk['name'] === $name)) {
                return true;
            }
        }

        return false;
    }
};
