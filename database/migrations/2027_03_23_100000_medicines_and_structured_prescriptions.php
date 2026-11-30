<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * OPD Phase B, additive only.
 *
 *  - medicines: the clinic's prescribing catalogue (organization-wide). It stands on its own, so prescribing works for a clinic with no pharmacy;
 *    `inventory_item_id` optionally links a medicine to a stock item for later dispensing. Nothing here touches stock or billing.
 *  - patient_prescriptions: draft / final / superseded status, who finalized and when, and the link between a corrected prescription and the
 *    one it replaces (version, supersedes_id, correction_reason). EXISTING prescriptions become "final": they were already issued, and from now on
 *    a final prescription is never edited, only corrected by a new linked version.
 *  - patient_prescription_items: structured fields (medicine, strength, form, route, dose, frequency, timing, duration, quantity, refills, start
 *    date, notes). The earlier free-text columns (drug, dosage, frequency, duration, instructions) stay and are still filled (composed from the
 *    structured values), so every old record, print and timeline entry keeps working unchanged.
 *
 * Idempotent. No existing value is changed except the new status of existing prescriptions (final).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('medicines')) {
            Schema::create('medicines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->restrictOnDelete();
                $table->string('name', 150);
                $table->string('generic_name', 150)->nullable();
                $table->string('brand_name', 150)->nullable();
                $table->string('strength', 60)->nullable();
                $table->string('dosage_form', 30)->nullable();
                $table->string('route', 30)->nullable();
                $table->string('manufacturer', 150)->nullable();
                $table->string('unit', 20)->nullable();
                $table->char('dedupe_key', 40);
                $table->unsignedBigInteger('inventory_item_id')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['organization_id', 'dedupe_key']);
                $table->unique(['organization_id', 'inventory_item_id']);   // one stock item belongs to at most one medicine (NULLs may repeat)
                $table->index(['organization_id', 'is_active', 'name']);
                $table->foreign('inventory_item_id')->references('id')->on('inventory_items')->nullOnDelete();
            });
        }

        Schema::table('patient_prescriptions', function (Blueprint $table) {
            if (! Schema::hasColumn('patient_prescriptions', 'status')) {
                $table->string('status', 12)->default('draft')->after('advice');
                $table->timestamp('finalized_at')->nullable()->after('status');
                $table->foreignId('finalized_by')->nullable()->after('finalized_at')->constrained('users')->nullOnDelete();
                $table->unsignedSmallInteger('version')->default(1)->after('finalized_by');
                $table->foreignId('supersedes_id')->nullable()->after('version')->constrained('patient_prescriptions')->nullOnDelete();
                $table->timestamp('superseded_at')->nullable()->after('supersedes_id');
                $table->string('correction_reason', 255)->nullable()->after('superseded_at');
                $table->index(['patient_id', 'status']);
            }
        });

        // Prescriptions written before statuses existed were already issued to patients: they are final (immutable) from now on.
        DB::table('patient_prescriptions')->whereNull('finalized_at')->where('status', 'draft')->update(['status' => 'final', 'finalized_at' => DB::raw('created_at')]);

        Schema::table('patient_prescription_items', function (Blueprint $table) {
            if (! Schema::hasColumn('patient_prescription_items', 'medicine_id')) {
                $table->foreignId('medicine_id')->nullable()->after('position')->constrained('medicines')->nullOnDelete();
                $table->string('strength', 60)->nullable()->after('drug');
                $table->string('dosage_form', 30)->nullable()->after('strength');
                $table->string('route', 30)->nullable()->after('dosage_form');
                $table->decimal('dose_amount', 8, 2)->nullable()->after('route');
                $table->string('dose_unit', 20)->nullable()->after('dose_amount');
                $table->string('frequency_code', 20)->nullable()->after('dosage');
                $table->unsignedSmallInteger('frequency_hours')->nullable()->after('frequency_code');
                $table->decimal('sched_morning', 5, 2)->nullable()->after('frequency_hours');
                $table->decimal('sched_afternoon', 5, 2)->nullable()->after('sched_morning');
                $table->decimal('sched_night', 5, 2)->nullable()->after('sched_afternoon');
                $table->string('timing', 20)->nullable()->after('frequency');
                $table->unsignedSmallInteger('duration_value')->nullable()->after('timing');
                $table->string('duration_unit', 10)->nullable()->after('duration_value');
                $table->decimal('quantity', 10, 2)->nullable()->after('duration');
                $table->string('quantity_unit', 20)->nullable()->after('quantity');
                $table->unsignedTinyInteger('refills')->nullable()->after('quantity_unit');
                $table->date('start_date')->nullable()->after('refills');
                $table->text('notes')->nullable()->after('instructions');
            }
        });
    }

    public function down(): void
    {
        Schema::table('patient_prescription_items', function (Blueprint $table) {
            if (Schema::hasColumn('patient_prescription_items', 'medicine_id')) {
                $table->dropForeign(['medicine_id']);
                $table->dropColumn(['medicine_id', 'strength', 'dosage_form', 'route', 'dose_amount', 'dose_unit', 'frequency_code', 'frequency_hours', 'sched_morning', 'sched_afternoon', 'sched_night', 'timing', 'duration_value', 'duration_unit', 'quantity', 'quantity_unit', 'refills', 'start_date', 'notes']);
            }
        });
        Schema::table('patient_prescriptions', function (Blueprint $table) {
            if (Schema::hasColumn('patient_prescriptions', 'status')) {
                $table->dropForeign(['finalized_by']);
                $table->dropForeign(['supersedes_id']);
                $table->dropIndex(['patient_id', 'status']);
                $table->dropColumn(['status', 'finalized_at', 'finalized_by', 'version', 'supersedes_id', 'superseded_at', 'correction_reason']);
            }
        });
        Schema::dropIfExists('medicines');
    }
};
