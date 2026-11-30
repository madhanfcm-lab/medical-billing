<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Decides whether an organization is the untouched placeholder clinic ("My Clinic") that every migration creates.
 *
 * Deliberately conservative: ANY doubt means "configured". Calling a real clinic a placeholder would hide or exclude real
 * data; calling a placeholder "configured" only shows it as an ordinary customer. It is a placeholder only if every rule
 * of docs/transformation/PLAN.md section 4 holds. Plain queries (never models), so no tenant scope can interfere, and
 * soft-deleted rows count as evidence.
 *
 * The same rules are repeated, with plain queries and no application classes, inside the migration
 * 2027_01_02_100001 (a migration must not depend on code that changes later). A test keeps the two lists identical.
 */
class PlaceholderDetector
{
    public const PLACEHOLDER_NAME = 'My Clinic';

    public const DEFAULT_MAX_BRANCHES = 1000;

    public const DEFAULT_GRACE_DAYS = 7;

    /**
     * Rule 5: every business-record table that carries organization_id (directly or, for children, through the parent).
     * Tables that do not exist yet (added by later waves) are skipped, so listing them early is safe.
     *
     * @var list<string>
     */
    public const EVIDENCE_TABLES = [
        'patients', 'visits', 'invoices', 'payments', 'emi_plans', 'follow_ups', 'appointments', 'doctors', 'doctor_schedules',
        'doctor_time_offs', 'employees', 'attendances', 'salary_payments', 'payroll_structures', 'payroll_runs', 'payroll_entries',
        'expenses', 'expense_recurrings', 'inventory_items', 'inventory_stocks', 'inventory_batches', 'inventory_movements',
        'inventory_purchases', 'inventory_transfers', 'inventory_suppliers', 'dental_findings', 'dental_plans', 'dental_plan_items',
        'dental_notes', 'dental_attachments', 'patient_accounts', 'patient_medical_profiles', 'patient_conditions',
        'patient_medications', 'patient_clinical_notes', 'patient_prescriptions', 'patient_documents', 'enquiries',
        'number_sequences',
        // later waves (skipped while the table does not exist)
        'inventory_purchase_returns', 'visit_consultations', 'therapy_plans', 'therapy_sessions',
        // a specialty someone chose is a decision
        'organization_specialties',
    ];

    /** Rule 6: configuration tables where ANY row is evidence (no migration or system seeder creates rows in them). */
    public const CONFIG_TABLES_EMPTY = ['departments', 'services', 'inventory_categories'];

    /** Rule 6: expense categories the system itself creates (the migration seeder, and A-3's rename of one of them). */
    public const SYSTEM_EXPENSE_CATEGORIES = [
        'Rent', 'Electricity', 'Internet', 'Staff-related', 'Dental materials', 'Clinical supplies (not tracked in stock)',
        'Equipment maintenance', 'Marketing', 'Office', 'Other operating',
    ];

    /**
     * Tables that carry organization_id but are covered by a rule other than rule 5 (the drift-guard test uses this list).
     *
     * @var list<string>
     */
    public const OTHER_RULE_TABLES = [
        'branches', 'users', 'settings', 'expense_categories', 'organization_payments', 'subscription_orders',
        ...self::CONFIG_TABLES_EMPTY,
    ];

    /**
     * Audit noise written by logins and platform actions: real activity also leaves rows in the tables above.
     * consultation_diagnoses is a child of visit_consultations (always written with it, and that table is already evidence).
     * medicines is the prescribing catalogue: set-up data that can be added before the clinic has seen a patient, so it is not evidence of use.
     * dispensings (and their lines) only exist against a finalized prescription, and patient_prescriptions is already evidence.
     * investigations is the test catalogue (set-up data, like medicines); investigation_requests only exist for a patient, who is already evidence.
     * prescription_templates is a doctor's saved prescriptions (set-up convenience, no patient). care_plans only exist for a patient, who is already evidence.
     * organization_role_permissions is a clinic's own set-up (which role may do what), not evidence of use.
     */
    public const IGNORED_TABLES = ['activity_logs', 'platform_activity', 'consultation_diagnoses', 'medicines', 'dispensings', 'investigations', 'investigation_requests', 'organization_role_permissions', 'prescription_templates', 'care_plans'];

    /** The placeholder test only (no state check): is this organization pristine right now? */
    public function looksUntouched(Organization|int $organization): bool
    {
        return $this->untouchedReason($organization) === null;
    }

    /**
     * Null when the organization is pristine; otherwise a short text naming the first piece of evidence found
     * (used by the review/report screens and by tests to say why).
     */
    public function untouchedReason(Organization|int $organization): ?string
    {
        $id = $organization instanceof Organization ? $organization->id : $organization;
        $org = DB::table('organizations')->where('id', $id)->first();
        if ($org === null) {
            return 'no such organization';
        }

        // 1. the only organization, named exactly "My Clinic"
        if (DB::table('organizations')->count() !== 1) {
            return 'another organization exists';
        }
        if ($org->name !== self::PLACEHOLDER_NAME) {
            return 'the name was changed';
        }

        // 2. the organization record itself, and its subscription trail
        if (! (bool) $org->is_active || $org->trial_ends_at !== null || $org->paid_until !== null || $org->price_per_branch !== null
            || (int) $org->grace_days !== self::DEFAULT_GRACE_DAYS || $org->notes !== null
            || (int) $org->max_branches !== self::DEFAULT_MAX_BRANCHES || $org->subdomain !== null) {
            return 'the organization record was edited';
        }
        foreach (['organization_payments', 'subscription_orders'] as $table) {
            if ($this->has($table, $id)) {
                return "rows in {$table}";
            }
        }
        if (Schema::hasTable('api_tokens') && DB::table('api_tokens')->whereIn('user_id', DB::table('users')->where('organization_id', $id)->select('id'))->exists()) {
            return 'rows in api_tokens';
        }

        // 3. one unmodified "Main Branch"
        $branches = DB::table('branches')->where('organization_id', $id)->get();
        if ($branches->count() !== 1 || ! $this->branchUnmodified($branches->first())) {
            return 'the branch was changed or another branch exists';
        }

        // 4. no user other than a super admin
        if (DB::table('users')->where('organization_id', $id)->where(fn ($q) => $q->where('is_super_admin', false)->orWhereNull('is_super_admin'))->exists()) {
            return 'a clinic login exists';
        }

        // 5. every business table is empty for this organization
        foreach (self::EVIDENCE_TABLES as $table) {
            if ($this->has($table, $id)) {
                return "rows in {$table}";
            }
        }

        // 6. configuration tables hold only what the system itself creates
        foreach (self::CONFIG_TABLES_EMPTY as $table) {
            if ($this->has($table, $id)) {
                return "rows in {$table}";
            }
        }
        if (Schema::hasTable('expense_categories') && DB::table('expense_categories')->where('organization_id', $id)->whereNotIn('name', self::SYSTEM_EXPENSE_CATEGORIES)->exists()) {
            return 'a custom expense category exists';
        }

        // 7. settings: only the key the system writes, unchanged
        $unknown = DB::table('settings')->where('organization_id', $id)
            ->where(fn ($q) => $q->where('key', '!=', 'hospital_name')->orWhere('value', '!=', self::PLACEHOLDER_NAME))->exists();
        if ($unknown) {
            return 'settings were saved';
        }

        return null;
    }

    /**
     * The live answer used by the UI: the stored flag AND a fresh look. The moment evidence appears the organization is
     * switched to "configured" and stays so (the stored flag is never trusted on its own).
     */
    public function isPlaceholder(Organization $organization): bool
    {
        if ($organization->setup_state !== 'placeholder') {
            return false;
        }
        if ($this->looksUntouched($organization)) {
            return true;
        }
        $this->markConfigured($organization);

        return false;
    }

    public function markConfigured(Organization $organization): void
    {
        if ($organization->setup_state !== 'configured') {
            DB::table('organizations')->where('id', $organization->id)->update(['setup_state' => 'configured']);
            $organization->setup_state = 'configured';
            $organization->syncOriginal();
        }
    }

    /** Re-check every organization still flagged as a placeholder (at most a handful). */
    public function reconcileAll(): void
    {
        Organization::query()->where('setup_state', 'placeholder')->get()->each(fn (Organization $o) => $this->isPlaceholder($o));
    }

    private function has(string $table, int $organizationId): bool
    {
        return Schema::hasTable($table) && DB::table($table)->where('organization_id', $organizationId)->exists();
    }

    private function branchUnmodified(object $b): bool
    {
        $attrs = (array) $b;
        if ($b->name !== 'Main Branch' || $b->code !== 'MAIN' || ! (bool) $b->is_active) {
            return false;
        }
        foreach (['address', 'phone', 'email'] as $field) {
            if (array_key_exists($field, $attrs) && $attrs[$field] !== null && $attrs[$field] !== '') {
                return false;
            }
        }

        return true;
    }
}
