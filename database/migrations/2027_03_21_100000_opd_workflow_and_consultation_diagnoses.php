<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * OPD Phase A / A2, additive only.
 *
 *  - appointments: how it came about (booked | walk_in) and when the patient arrived / the doctor started. Existing rows keep
 *    source "booked" and null times; nothing is rewritten.
 *  - consultation_diagnoses: the diagnoses of a consultation as real rows (a primary one plus any number of additional ones, each with an
 *    optional code and notes), instead of one free-text value inside the template JSON. The JSON `diagnosis` value stays as it is (old
 *    records, prints and templates keep working); the primary diagnosis of every existing consultation is copied into a row once.
 *
 * Idempotent. Platform rows are never touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            if (! Schema::hasColumn('appointments', 'source')) {
                $table->string('source', 20)->default('booked')->after('status');
            }
            if (! Schema::hasColumn('appointments', 'checked_in_at')) {
                $table->timestamp('checked_in_at')->nullable()->after('confirmed_at');
            }
            if (! Schema::hasColumn('appointments', 'consultation_started_at')) {
                $table->timestamp('consultation_started_at')->nullable()->after('checked_in_at');
            }
        });

        if (! Schema::hasTable('consultation_diagnoses')) {
            Schema::create('consultation_diagnoses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->restrictOnDelete();
                $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
                $table->foreignId('visit_consultation_id')->constrained()->cascadeOnDelete();
                $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
                $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
                $table->unsignedSmallInteger('position')->default(0);
                $table->boolean('is_primary')->default(false);
                $table->string('diagnosis', 255);
                $table->string('code', 30)->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['visit_consultation_id', 'position']);
                $table->index(['patient_id', 'created_at']);
                $table->index(['organization_id', 'diagnosis']);
            });
        }

        $this->backfillPrimaryDiagnoses();
    }

    private function backfillPrimaryDiagnoses(): void
    {
        DB::table('visit_consultations')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                if (DB::table('consultation_diagnoses')->where('visit_consultation_id', $row->id)->exists()) {
                    continue;
                }
                $data = json_decode((string) $row->data, true);
                $text = is_array($data) ? trim((string) ($data['diagnosis'] ?? '')) : '';
                if ($text === '' || $row->organization_id === null) {
                    continue;
                }
                DB::table('consultation_diagnoses')->insert([
                    'organization_id' => $row->organization_id, 'branch_id' => $row->branch_id, 'visit_consultation_id' => $row->id,
                    'visit_id' => $row->visit_id, 'patient_id' => $row->patient_id, 'position' => 0, 'is_primary' => true,
                    'diagnosis' => mb_substr(preg_replace('/\s+/', ' ', $text), 0, 255), 'created_at' => $row->created_at, 'updated_at' => $row->updated_at,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_diagnoses');
        Schema::table('appointments', function (Blueprint $table) {
            foreach (['consultation_started_at', 'checked_in_at', 'source'] as $c) {
                if (Schema::hasColumn('appointments', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
