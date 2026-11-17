<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 2: dental charting, treatment plans, clinical notes and private attachments. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        // What the dentist found on a tooth. Append-only history: a wrong entry is voided, never edited or deleted.
        Schema::create('dental_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tooth', 2);                       // FDI two-digit number
            $table->string('condition', 20);
            $table->string('surfaces', 8)->nullable();        // e.g. "MOD"
            $table->text('notes')->nullable();
            $table->date('recorded_on');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'tooth', 'recorded_on']);
            $table->index(['organization_id', 'branch_id']);
        });

        Schema::create('dental_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();   // responsible doctor
            $table->string('title', 150);
            $table->text('diagnosis')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending');   // derived from the procedures by DentalPlanService
            $table->date('start_date')->nullable();
            $table->date('target_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'branch_id', 'status']);
            $table->index(['patient_id', 'status']);
        });

        Schema::create('dental_plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('dental_plan_id')->constrained('dental_plans')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();    // catalogue item: needed to bill
            $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();      // the visit it was carried out in
            $table->string('description', 255);
            $table->json('teeth')->nullable();                                              // list of FDI numbers
            $table->string('priority', 10)->default('normal');
            $table->string('status', 20)->default('pending');
            $table->decimal('estimated_price', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->date('planned_date')->nullable();
            $table->date('completed_on')->nullable();
            // The billing link: a procedure is billed once. Kept even after the invoice is paid; ignored if the invoice is cancelled.
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->restrictOnDelete();
            $table->foreignId('invoice_item_id')->nullable()->constrained('invoice_items')->restrictOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['dental_plan_id', 'sort_order']);
            $table->index(['patient_id', 'status']);
        });

        Schema::create('dental_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('dental_plan_id')->nullable()->constrained('dental_plans')->restrictOnDelete();
            $table->foreignId('dental_plan_item_id')->nullable()->constrained('dental_plan_items')->restrictOnDelete();
            $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 15);                       // treatment | diagnosis | procedure
            $table->string('tooth', 2)->nullable();
            $table->text('body');
            $table->date('noted_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'noted_on']);
        });

        // X-rays, before/after photos and consent records. Files live on the private disk; a consent may be recorded without a file.
        Schema::create('dental_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('dental_plan_id')->nullable()->constrained('dental_plans')->restrictOnDelete();
            $table->foreignId('dental_plan_item_id')->nullable()->constrained('dental_plan_items')->restrictOnDelete();
            $table->string('kind', 15);
            $table->string('title', 150);
            $table->string('tooth', 2)->nullable();
            $table->date('taken_on');
            $table->string('signed_by', 150)->nullable();     // consent: who consented (patient / guardian)
            $table->text('notes')->nullable();
            $table->string('path')->nullable();               // private disk path; never exposed
            $table->string('original_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['patient_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dental_attachments');
        Schema::dropIfExists('dental_notes');
        Schema::dropIfExists('dental_plan_items');
        Schema::dropIfExists('dental_plans');
        Schema::dropIfExists('dental_findings');
    }
};
