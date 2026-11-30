<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 0 (ease layer), additive only: which of the clinic's specialties a doctor practises. In a clinic with several specialties this lets
 * "start consultation" open the doctor's own form straight away instead of asking. A doctor with no row behaves exactly as before.
 * The doctor already belongs to one clinic, so this table needs no clinic column of its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('doctor_specialties')) {
            return;
        }
        Schema::create('doctor_specialties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->string('specialty', 30);
            $table->timestamps();

            $table->unique(['doctor_id', 'specialty']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_specialties');
    }
};
