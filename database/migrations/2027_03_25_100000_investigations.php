<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * OPD Phase D, additive only: internal investigations (lab tests, imaging, ECG and other diagnostics).
 *
 *  - investigations: the clinic's catalogue (organization-wide). `service_id` optionally links an entry to the EXISTING billing service, so price,
 *    GST and HSN live in one place (the services table) and nothing is duplicated.
 *  - investigation_requests / investigation_items: a doctor's request (patient, visit, doctor, date, notes) and its tests, each with its own
 *    status (requested, in progress, resulted, cancelled), result, price snapshot and the invoice line that billed it.
 *  - patient_documents.investigation_item_id: a result file is an ordinary patient document (same private disk, same access log) tied to its test.
 *  - invoice_items.investigation_item_id (unique): a test can be billed once, enforced by the database.
 *  - permissions investigations.view / request / result / bill / manage, a "lab_technician" role, and the permissions added to existing roles.
 *
 * There is NO external laboratory integration: results are entered or attached by the clinic's own staff.
 * Idempotent. No existing row changes (roles only gain permissions).
 */
return new class extends Migration
{
    private const PERMISSIONS = ['investigations.view', 'investigations.request', 'investigations.result', 'investigations.bill', 'investigations.manage'];

    private const ROLES = [
        'doctor' => ['investigations.view', 'investigations.request', 'investigations.result'],
        'receptionist' => ['investigations.view', 'investigations.bill'],
        'lab_technician' => ['dashboard.view', 'patients.view', 'investigations.view', 'investigations.result'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('investigations')) {
            Schema::create('investigations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->restrictOnDelete();
                $table->string('name', 150);
                $table->string('category', 20);
                $table->unsignedBigInteger('service_id')->nullable();
                $table->string('preparation', 255)->nullable();
                $table->char('dedupe_key', 40);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['organization_id', 'dedupe_key']);
                $table->index(['organization_id', 'is_active', 'name']);
                $table->foreign('service_id')->references('id')->on('services')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('investigation_requests')) {
            Schema::create('investigation_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->restrictOnDelete();
                $table->foreignId('branch_id')->constrained()->restrictOnDelete();
                $table->foreignId('patient_id')->constrained()->restrictOnDelete();
                $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
                $table->date('requested_on');
                $table->text('clinical_notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['patient_id', 'requested_on']);
                $table->index(['branch_id', 'requested_on']);
            });
        }

        if (! Schema::hasTable('investigation_items')) {
            Schema::create('investigation_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('investigation_request_id')->constrained()->restrictOnDelete();
                $table->unsignedBigInteger('investigation_id')->nullable();
                $table->string('name', 150);                                 // snapshot: the catalogue entry may be renamed or switched off later
                $table->string('category', 20);
                $table->string('instructions', 255)->nullable();
                $table->unsignedBigInteger('service_id')->nullable();
                $table->decimal('unit_price', 12, 2)->nullable();            // null = no charge set; such a test is never billed
                $table->decimal('gst_percent', 5, 2)->default(0);
                $table->string('hsn_code', 20)->nullable();
                $table->string('status', 12)->default('requested');
                $table->text('result_summary')->nullable();
                $table->string('result_flag', 12)->nullable();
                $table->date('resulted_on')->nullable();
                $table->foreignId('resulted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('cancel_reason', 255)->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();

                $table->index(['status']);
                $table->foreign('investigation_id')->references('id')->on('investigations')->nullOnDelete();
                $table->foreign('service_id')->references('id')->on('services')->nullOnDelete();
            });
        }

        Schema::table('patient_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('patient_documents', 'investigation_item_id')) {
                $table->unsignedBigInteger('investigation_item_id')->nullable()->after('visit_id');
                $table->index('investigation_item_id');
                $table->foreign('investigation_item_id')->references('id')->on('investigation_items')->nullOnDelete();
            }
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            if (! Schema::hasColumn('invoice_items', 'investigation_item_id')) {
                $table->unsignedBigInteger('investigation_item_id')->nullable()->unique()->after('dispensing_line_id');
                $table->foreign('investigation_item_id')->references('id')->on('investigation_items')->restrictOnDelete();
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
        foreach (self::ROLES as $role => $names) {
            foreach ($names as $name) {
                Permission::findOrCreate($name, 'web');
            }
            $r = Role::where('name', $role)->where('guard_name', 'web')->first();
            if ($r === null && $role === 'lab_technician') {
                $r = Role::create(['name' => $role, 'guard_name' => 'web']);   // the one role this module introduces
            }
            $r?->givePermissionTo($names);                                    // existing roles only GAIN permissions
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            if (Schema::hasColumn('invoice_items', 'investigation_item_id')) {
                $table->dropForeign(['investigation_item_id']);
                $table->dropUnique(['investigation_item_id']);
                $table->dropColumn('investigation_item_id');
            }
        });
        Schema::table('patient_documents', function (Blueprint $table) {
            if (Schema::hasColumn('patient_documents', 'investigation_item_id')) {
                $table->dropForeign(['investigation_item_id']);
                $table->dropIndex(['investigation_item_id']);
                $table->dropColumn('investigation_item_id');
            }
        });
        Schema::dropIfExists('investigation_items');
        Schema::dropIfExists('investigation_requests');
        Schema::dropIfExists('investigations');
    }
};
