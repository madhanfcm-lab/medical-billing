<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (financial analytics): additive indexes only, for the date-range aggregations the dashboard and the
 * analytics reports run on every load. Nothing is changed or dropped; safe on existing installs.
 */
return new class extends Migration
{
    /** table => [index name => columns] */
    private const INDEXES = [
        'payments' => [
            'payments_branch_date_idx' => ['branch_id', 'payment_date'],
            'payments_invoice_idx' => ['invoice_id'],
        ],
        'invoices' => [
            'invoices_branch_date_idx' => ['branch_id', 'invoice_date'],
            'invoices_doctor_date_idx' => ['doctor_id', 'invoice_date'],
        ],
        'emi_plans' => [
            'emi_plans_status_invoice_idx' => ['status', 'invoice_id'],
        ],
        'visits' => [
            'visits_patient_date_idx' => ['patient_id', 'visit_date'],
            'visits_branch_date_idx' => ['branch_id', 'visit_date'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $name => $columns) {
                if (! Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach (array_keys($indexes) as $name) {
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
    }
};
