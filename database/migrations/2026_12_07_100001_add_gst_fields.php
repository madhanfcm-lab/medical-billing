<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7. All columns are nullable and additive: existing rows are untouched and keep reporting as before.
 *  - services.hsn_sac: the HSN (goods) / SAC (services) code of a catalogue entry
 *  - invoice_items.hsn_sac: copy of that code taken when the invoice is saved (invoices are immutable)
 *  - invoices.supply_state_code: GST state code of the place of supply, taken from the patient when the invoice is saved
 *  - patients.state_code: GST state code (two digits) of the patient's state, optional
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $t) {
            $t->string('hsn_sac', 8)->nullable()->after('gst_percent');
        });
        Schema::table('invoice_items', function (Blueprint $t) {
            $t->string('hsn_sac', 8)->nullable()->after('gst_percent');
        });
        Schema::table('invoices', function (Blueprint $t) {
            $t->string('supply_state_code', 2)->nullable()->after('invoice_date');
        });
        Schema::table('patients', function (Blueprint $t) {
            $t->string('state_code', 2)->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('patients', fn (Blueprint $t) => $t->dropColumn('state_code'));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('supply_state_code'));
        Schema::table('invoice_items', fn (Blueprint $t) => $t->dropColumn('hsn_sac'));
        Schema::table('services', fn (Blueprint $t) => $t->dropColumn('hsn_sac'));
    }
};
