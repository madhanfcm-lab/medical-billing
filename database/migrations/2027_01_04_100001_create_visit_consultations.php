<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The template-driven consultation (docs/phase-b1-consultations.md): one row per visit and specialty. The shared tables get no
 * specialty columns; everything specialty-specific lives in the JSON `data`, stamped with the template key and version so a record
 * written under an older template stays readable after the template changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visit_consultations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('specialty', 40);
            $table->string('template_key', 60);
            $table->unsignedSmallInteger('template_version');
            $table->json('data');
            $table->string('status', 10)->default('draft');
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('follow_up_id')->nullable()->constrained('follow_ups')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['visit_id', 'specialty']);
            $table->index(['patient_id', 'created_at']);
            $table->index(['organization_id', 'specialty', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_consultations');
    }
};
