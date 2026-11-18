<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * organizations.setup_state: 'placeholder' (the untouched "My Clinic" every migration creates) | 'configured'.
 *
 * Marks the placeholder using the conservative rules of docs/transformation/PLAN.md section 4: any doubt = configured.
 * Plain queries only (no models, no application classes), so later code changes can never break this migration. The same
 * rules live in App\Services\PlaceholderDetector; a test keeps the table lists identical.
 */
return new class extends Migration
{
    public const EVIDENCE_TABLES = [
        'patients', 'visits', 'invoices', 'payments', 'emi_plans', 'follow_ups', 'appointments', 'doctors', 'doctor_schedules',
        'doctor_time_offs', 'employees', 'attendances', 'salary_payments', 'payroll_structures', 'payroll_runs', 'payroll_entries',
        'expenses', 'expense_recurrings', 'inventory_items', 'inventory_stocks', 'inventory_batches', 'inventory_movements',
        'inventory_purchases', 'inventory_transfers', 'inventory_suppliers', 'dental_findings', 'dental_plans', 'dental_plan_items',
        'dental_notes', 'dental_attachments', 'patient_accounts', 'patient_medical_profiles', 'patient_conditions',
        'patient_medications', 'patient_clinical_notes', 'patient_prescriptions', 'patient_documents', 'enquiries',
        'website_articles', 'website_cases', 'website_events', 'website_photos', 'website_treatments', 'website_visits',
        'number_sequences',
        'inventory_purchase_returns', 'inventory_purchase_return_items', 'visit_consultations', 'therapy_plans', 'therapy_sessions',
        'organization_specialties',
    ];

    public const CONFIG_TABLES_EMPTY = ['departments', 'services', 'inventory_categories'];

    public const SYSTEM_EXPENSE_CATEGORIES = [
        'Rent', 'Electricity', 'Internet', 'Staff-related', 'Dental materials', 'Clinical supplies (not tracked in stock)',
        'Equipment maintenance', 'Marketing', 'Office', 'Other operating',
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('organizations', 'setup_state')) {
            Schema::table('organizations', function (Blueprint $table) {
                $table->string('setup_state', 20)->default('configured');
            });
        }

        // Idempotent: only organizations still flagged 'configured' by the column default are examined, and only a
        // pristine one is changed. Running twice changes nothing.
        foreach (DB::table('organizations')->orderBy('id')->get() as $org) {
            if ($org->setup_state === 'configured' && $this->untouched($org)) {
                DB::table('organizations')->where('id', $org->id)->update(['setup_state' => 'placeholder']);
            }
        }
    }

    /** Drops the flag only (harmless). */
    public function down(): void
    {
        if (Schema::hasColumn('organizations', 'setup_state')) {
            Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('setup_state'));
        }
    }

    private function has(string $table, int $id): bool
    {
        return Schema::hasTable($table) && DB::table($table)->where('organization_id', $id)->exists();
    }

    private function untouched(object $org): bool
    {
        $id = (int) $org->id;
        if (DB::table('organizations')->count() !== 1 || $org->name !== 'My Clinic') {
            return false;
        }
        if (! (bool) $org->is_active || $org->trial_ends_at !== null || $org->paid_until !== null || $org->price_per_branch !== null
            || (int) $org->grace_days !== 7 || $org->notes !== null || (int) $org->max_branches !== 1000 || $org->subdomain !== null) {
            return false;
        }
        foreach (['organization_payments', 'subscription_orders'] as $table) {
            if ($this->has($table, $id)) {
                return false;
            }
        }
        if (Schema::hasTable('api_tokens') && DB::table('api_tokens')->whereIn('user_id', DB::table('users')->where('organization_id', $id)->select('id'))->exists()) {
            return false;
        }

        $branches = DB::table('branches')->where('organization_id', $id)->get();
        if ($branches->count() !== 1) {
            return false;
        }
        $b = (array) $branches->first();
        if ($b['name'] !== 'Main Branch' || $b['code'] !== 'MAIN' || ! (bool) $b['is_active']) {
            return false;
        }
        foreach (['address', 'phone', 'email', 'photo_path', 'landmark', 'maps_url', 'hours', 'facilities', 'whatsapp', 'latitude', 'longitude', 'seo_title', 'seo_description', 'about', 'areas'] as $field) {
            if (array_key_exists($field, $b) && $b[$field] !== null && $b[$field] !== '') {
                return false;
            }
        }
        if (array_key_exists('show_on_website', $b) && ! (bool) $b['show_on_website']) {
            return false;
        }
        if (array_key_exists('slug', $b) && ! in_array($b['slug'], [null, '', 'main-branch'], true)) {
            return false;
        }

        if (DB::table('users')->where('organization_id', $id)->where(fn ($q) => $q->where('is_super_admin', false)->orWhereNull('is_super_admin'))->exists()) {
            return false;
        }
        foreach (array_merge(self::EVIDENCE_TABLES, self::CONFIG_TABLES_EMPTY) as $table) {
            if ($this->has($table, $id)) {
                return false;
            }
        }
        if (Schema::hasTable('expense_categories') && DB::table('expense_categories')->where('organization_id', $id)->whereNotIn('name', self::SYSTEM_EXPENSE_CATEGORIES)->exists()) {
            return false;
        }

        return ! DB::table('settings')->where('organization_id', $id)
            ->where(fn ($q) => $q->where('key', '!=', 'hospital_name')->orWhere('value', '!=', 'My Clinic'))->exists();
    }
};
