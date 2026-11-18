<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Specialties per organization, then the usage-based backfill of docs/transformation/PLAN.md section 5.1.
 *
 * Plain DB::table queries only (no models, no application classes). Idempotent: only organizations whose
 * specialty_state is still unset are classified, an organization that already has a state is never overwritten, and
 * nothing is ever deleted or disabled. App\Services\SpecialtyService repeats the evidence terms for the review screen;
 * a test keeps the lists identical.
 */
return new class extends Migration
{
    public const DENTAL_TERMS = ['dental', 'dentist', 'orthodont', 'endodont', 'periodont', 'prosthodont', 'pedodont', 'oral', 'maxillofacial', 'implant', 'tooth', 'teeth'];

    public const SERVICE_EXTRA_TERMS = ['root canal', 'scaling', 'extraction', 'crown', 'denture', 'braces', 'aligner'];

    public const DENTAL_RECORD_TABLES = ['dental_findings', 'dental_plans', 'dental_notes', 'dental_attachments'];

    public function up(): void
    {
        if (! Schema::hasTable('organization_specialties')) {
            Schema::create('organization_specialties', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->string('specialty', 30);
                $table->boolean('is_enabled')->default(true);
                $table->string('source', 30)->default('manual');   // manual | setup | create | backfill_usage | backfill_config | backfill_unreviewed
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['organization_id', 'specialty']);
            });
        }

        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasColumn('organizations', 'primary_specialty')) {
                $table->string('primary_specialty', 30)->nullable();
            }
            if (! Schema::hasColumn('organizations', 'specialty_state')) {
                $table->string('specialty_state', 20)->nullable();   // unconfigured | pending_review | confirmed (null = not classified yet)
            }
        });

        $this->backfill();
    }

    /**
     * Removes the added table and columns only. Specialty choices and review confirmations made after the migration are
     * lost (recovery = backup); no other data is touched.
     */
    public function down(): void
    {
        Schema::dropIfExists('organization_specialties');
        foreach (['primary_specialty', 'specialty_state'] as $column) {
            if (Schema::hasColumn('organizations', $column)) {
                Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }

    private function backfill(): void
    {
        $now = now();

        foreach (DB::table('organizations')->whereNull('specialty_state')->orderBy('id')->get() as $org) {
            $records = $this->hasDentalRecords((int) $org->id);
            $config = ! $records && $this->hasDentalConfig((int) $org->id);

            if ($records || $config) {
                $this->enable((int) $org->id, 'dental', $records ? 'backfill_usage' : 'backfill_config', $now);
                DB::table('organizations')->where('id', $org->id)->update(['primary_specialty' => 'dental', 'specialty_state' => 'confirmed']);
            } elseif (($org->setup_state ?? 'configured') === 'placeholder') {
                // pristine placeholder: nothing chosen, nothing enabled; Dental stays reachable through the gating rule
                DB::table('organizations')->where('id', $org->id)->update(['primary_specialty' => null, 'specialty_state' => 'unconfigured']);
            } else {
                // in use but no dental evidence: suggest General Medicine, KEEP Dental until a super admin confirms
                $this->enable((int) $org->id, 'general_medicine', 'backfill_unreviewed', $now);
                $this->enable((int) $org->id, 'dental', 'backfill_unreviewed', $now);
                DB::table('organizations')->where('id', $org->id)->update(['primary_specialty' => 'general_medicine', 'specialty_state' => 'pending_review']);
            }
        }
    }

    private function enable(int $organizationId, string $specialty, string $source, $now): void
    {
        DB::table('organization_specialties')->insertOrIgnore([
            'organization_id' => $organizationId, 'specialty' => $specialty, 'is_enabled' => true, 'source' => $source, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    /** E1: real dental records, including voided or cancelled ones (clinical history). */
    private function hasDentalRecords(int $organizationId): bool
    {
        foreach (self::DENTAL_RECORD_TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('organization_id', $organizationId)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** E2: dental configuration (case-insensitive substring match). */
    private function hasDentalConfig(int $organizationId): bool
    {
        $match = function ($query, array $columns, array $terms) {
            $query->where(function ($q) use ($columns, $terms) {
                foreach ($columns as $column) {
                    foreach ($terms as $term) {
                        $q->orWhereRaw('LOWER('.$column.') LIKE ?', ['%'.$term.'%']);
                    }
                }
            });
        };

        $checks = [
            ['doctors', ['specialization'], self::DENTAL_TERMS],
            ['departments', ['name'], self::DENTAL_TERMS],
            ['services', ['name', 'category'], array_merge(self::DENTAL_TERMS, self::SERVICE_EXTRA_TERMS)],
            ['website_treatments', ['title', 'category'], self::DENTAL_TERMS],
        ];
        foreach ($checks as [$table, $columns, $terms]) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $query = DB::table($table)->where('organization_id', $organizationId);   // soft-deleted rows count as evidence too
            $match($query, $columns, $terms);
            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }
};
