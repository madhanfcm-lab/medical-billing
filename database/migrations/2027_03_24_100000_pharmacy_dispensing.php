<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * OPD Phase C, additive only: optional pharmacy dispensing and medicine billing.
 *
 *  - medicines: how the pharmacy sells a medicine (price per prescribing unit, GST, HSN) and how its stock item is counted
 *    (pack_size = how many prescribing units one stock unit holds; 1 when the stock is counted in the same unit it is prescribed in).
 *  - dispensings / dispensing_lines / dispensing_batches: the record of what was actually handed over, from which batch (with its expiry), how much,
 *    by whom and when. A prescription never creates these; only a pharmacy confirmation does.
 *  - invoice_items.dispensing_line_id (unique): a dispensed line can be billed once, enforced by the database.
 *  - invoices.source: "pharmacy" marks a medicine bill, kept apart from consultation and treatment bills.
 *  - permissions pharmacy.view / pharmacy.dispense / pharmacy.bill and a "pharmacist" role (admin gets the permissions too).
 *
 * Idempotent. No existing row changes (the role and permissions are only created if missing).
 */
return new class extends Migration
{
    private const PERMISSIONS = ['pharmacy.view', 'pharmacy.dispense', 'pharmacy.bill'];

    private const PHARMACIST = ['dashboard.view', 'pharmacy.view', 'pharmacy.dispense', 'pharmacy.bill', 'inventory.view', 'invoices.view', 'payments.collect'];

    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $table) {
            if (! Schema::hasColumn('medicines', 'selling_price')) {
                $table->decimal('pack_size', 10, 3)->default(1)->after('inventory_item_id');
                $table->decimal('selling_price', 12, 2)->nullable()->after('pack_size');
                $table->decimal('gst_percent', 5, 2)->default(0)->after('selling_price');
                $table->string('hsn_code', 20)->nullable()->after('gst_percent');
            }
        });

        if (! Schema::hasTable('dispensings')) {
            Schema::create('dispensings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->restrictOnDelete();
                $table->foreignId('branch_id')->constrained()->restrictOnDelete();          // the branch whose stock was used
                $table->foreignId('patient_id')->constrained()->restrictOnDelete();
                $table->foreignId('prescription_id')->constrained('patient_prescriptions')->restrictOnDelete();
                $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
                $table->string('idempotency_key', 64);
                $table->date('dispensed_on');
                $table->foreignId('dispensed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('invoice_id')->nullable()->unique();
                $table->timestamps();

                $table->unique(['organization_id', 'idempotency_key']);
                $table->index(['prescription_id']);
                $table->index(['branch_id', 'dispensed_on']);
                $table->foreign('invoice_id')->references('id')->on('invoices')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('dispensing_lines')) {
            Schema::create('dispensing_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('dispensing_id')->constrained()->restrictOnDelete();
                $table->foreignId('prescription_item_id')->constrained('patient_prescription_items')->restrictOnDelete();
                $table->foreignId('medicine_id')->nullable()->constrained('medicines')->nullOnDelete();
                $table->foreignId('inventory_item_id')->constrained('inventory_items')->restrictOnDelete();
                $table->string('drug', 150);                              // the medicine as prescribed (snapshot)
                $table->unsignedInteger('quantity');                      // in the prescription's unit (whole units)
                $table->string('unit', 20)->nullable();
                $table->decimal('stock_quantity', 14, 3);                 // what left the shelf, in the stock item's unit
                $table->decimal('unit_price', 12, 2);                     // selling price per prescribing unit at that moment
                $table->decimal('gst_percent', 5, 2)->default(0);
                $table->string('hsn_code', 20)->nullable();
                $table->timestamps();

                $table->index('prescription_item_id');
            });
        }

        if (! Schema::hasTable('dispensing_batches')) {
            Schema::create('dispensing_batches', function (Blueprint $table) {
                $table->id();
                $table->foreignId('dispensing_line_id')->constrained()->restrictOnDelete();
                $table->foreignId('batch_id')->nullable()->constrained('inventory_batches')->nullOnDelete();
                $table->string('batch_no', 60)->nullable();              // snapshots: the lot may be edited or emptied later
                $table->date('expiry_date')->nullable();
                $table->decimal('stock_quantity', 14, 3);
                $table->foreignId('movement_id')->constrained('inventory_movements')->restrictOnDelete();
                $table->timestamps();
            });
        }

        Schema::table('invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('invoices', 'source')) {
                $table->string('source', 20)->nullable()->after('status');
                $table->index('source');
            }
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            if (! Schema::hasColumn('invoice_items', 'dispensing_line_id')) {
                $table->unsignedBigInteger('dispensing_line_id')->nullable()->unique()->after('service_id');
                $table->foreign('dispensing_line_id')->references('id')->on('dispensing_lines')->restrictOnDelete();
            }
        });

        $this->rolesAndPermissions();
    }

    private function rolesAndPermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        Role::findOrCreate('admin', 'web')->givePermissionTo(self::PERMISSIONS);
        $pharmacist = Role::findOrCreate('pharmacist', 'web');
        foreach (self::PHARMACIST as $name) {
            Permission::findOrCreate($name, 'web');
        }
        if ($pharmacist->permissions()->count() === 0) {
            $pharmacist->givePermissionTo(self::PHARMACIST);   // only a brand-new role gets the defaults: an existing one keeps whatever it was given
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            if (Schema::hasColumn('invoice_items', 'dispensing_line_id')) {
                $table->dropForeign(['dispensing_line_id']);
                $table->dropUnique(['dispensing_line_id']);
                $table->dropColumn('dispensing_line_id');
            }
        });
        Schema::table('invoices', function (Blueprint $table) {
            if (Schema::hasColumn('invoices', 'source')) {
                $table->dropIndex(['source']);
                $table->dropColumn('source');
            }
        });
        Schema::dropIfExists('dispensing_batches');
        Schema::dropIfExists('dispensing_lines');
        Schema::dropIfExists('dispensings');
        Schema::table('medicines', function (Blueprint $table) {
            if (Schema::hasColumn('medicines', 'selling_price')) {
                $table->dropColumn(['pack_size', 'selling_price', 'gst_percent', 'hsn_code']);
            }
        });
    }
};
