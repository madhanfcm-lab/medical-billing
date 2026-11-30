<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Phase 0 shared kit, additive only: CARE PLANS, a treatment or procedure plan with an estimate, used by the specialties that do not have a
 * dental-style chart (eye, skin, ENT, orthopaedics, gynaecology, general procedures). Dental plans and physiotherapy plans are separate and untouched.
 *
 *  - care_plans / care_plan_items: the plan (patient, doctor, specialty, status) and its lines (service, quantity, price, GST, status).
 *    A line's price is copied from the clinic's own service list when the line is added, so a later price change never alters an earlier estimate.
 *  - invoice_items.care_plan_item_id (unique): a line is billed at most once, enforced by the database. Billing is its own explicit step.
 *  - permissions care_plans.view / manage / bill (doctor: view + manage; receptionist: view + bill; admin: all).
 */
return new class extends Migration
{
    private const PERMISSIONS = ['care_plans.view', 'care_plans.manage', 'care_plans.bill'];

    private const ROLES = ['doctor' => ['care_plans.view', 'care_plans.manage'], 'receptionist' => ['care_plans.view', 'care_plans.bill']];

    public function up(): void
    {
        if (! Schema::hasTable('care_plans')) {
            Schema::create('care_plans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->restrictOnDelete();
                $table->foreignId('branch_id')->constrained()->restrictOnDelete();
                $table->foreignId('patient_id')->constrained()->restrictOnDelete();
                $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
                $table->string('specialty', 30)->nullable();
                $table->string('title', 150);
                $table->string('status', 12)->default('proposed');
                $table->text('notes')->nullable();
                $table->date('accepted_on')->nullable();
                $table->string('cancel_reason', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['patient_id', 'status']);
                $table->index(['branch_id', 'status']);
            });
        }

        if (! Schema::hasTable('care_plan_items')) {
            Schema::create('care_plan_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('care_plan_id')->constrained()->restrictOnDelete();
                $table->unsignedBigInteger('service_id')->nullable();
                $table->string('description', 200);
                $table->unsignedSmallInteger('quantity')->default(1);
                $table->decimal('unit_price', 12, 2);
                $table->decimal('gst_percent', 5, 2)->default(0);
                $table->string('hsn_code', 20)->nullable();
                $table->string('status', 12)->default('planned');
                $table->date('done_on')->nullable();
                $table->string('notes', 255)->nullable();
                $table->unsignedSmallInteger('position')->default(0);
                $table->timestamps();

                $table->foreign('service_id')->references('id')->on('services')->nullOnDelete();
            });
        }

        Schema::table('invoice_items', function (Blueprint $table) {
            if (! Schema::hasColumn('invoice_items', 'care_plan_item_id')) {
                $table->unsignedBigInteger('care_plan_item_id')->nullable()->unique()->after('investigation_item_id');
                $table->foreign('care_plan_item_id')->references('id')->on('care_plan_items')->restrictOnDelete();
            }
        });

        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            foreach (self::PERMISSIONS as $name) {
                Permission::findOrCreate($name, 'web');
            }
            Role::findOrCreate('admin', 'web')->givePermissionTo(self::PERMISSIONS);
            foreach (self::ROLES as $role => $names) {
                Role::where('name', $role)->where('guard_name', 'web')->first()?->givePermissionTo($names);   // existing roles only GAIN permissions
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            if (Schema::hasColumn('invoice_items', 'care_plan_item_id')) {
                $table->dropForeign(['care_plan_item_id']);
                $table->dropUnique(['care_plan_item_id']);
                $table->dropColumn('care_plan_item_id');
            }
        });
        Schema::dropIfExists('care_plan_items');
        Schema::dropIfExists('care_plans');
    }
};
