<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Physiotherapy: a plan of planned sessions, and the sessions actually given (pain before and after feeds the progress chart). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('therapy_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 150);
            $table->string('body_region', 60)->nullable();
            $table->text('diagnosis')->nullable();
            $table->text('goals')->nullable();
            $table->unsignedSmallInteger('planned_sessions');
            $table->date('start_date');
            $table->string('status', 15)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'status']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('therapy_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('therapy_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('session_no');
            $table->date('session_date');
            $table->unsignedTinyInteger('pain_before');
            $table->unsignedTinyInteger('pain_after');
            $table->json('modalities')->nullable();
            $table->text('exercises')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['therapy_plan_id', 'session_no']);
            $table->index(['patient_id', 'session_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('therapy_sessions');
        Schema::dropIfExists('therapy_plans');
    }
};
