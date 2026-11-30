<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 0 (ease layer), additive only: a doctor's saved prescriptions ("Viral fever", "Acute gastritis") to start a new prescription in one tap.
 * A template holds only generic content (the medicine lines, usual diagnosis and advice): never a patient, a date or an internal note. It is private to
 * its owner unless the owner shares it with the clinic. Starting from a template only pre-fills the form: the doctor still reviews and saves.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('prescription_templates')) {
            return;
        }
        Schema::create('prescription_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();     // the owner
            $table->string('name', 100);
            $table->boolean('shared')->default(false);
            $table->text('diagnosis')->nullable();
            $table->text('advice')->nullable();
            $table->json('items');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'user_id', 'name']);
            $table->index(['organization_id', 'shared']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_templates');
    }
};
