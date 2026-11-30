<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A missing allergy entry must never read as "no allergies". Two nullable columns let the record say which of three things is true:
 *   - allergies text present            -> recorded (allergies_verified_at says whether anyone has reviewed it with the patient)
 *   - allergy_status = 'none_known'     -> someone asked and recorded that the patient has no known allergies (on allergies_verified_at)
 *   - neither                           -> unknown / not recorded (every existing patient without text stays here: nothing is assumed)
 * Additive and idempotent: no existing value is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            if (! Schema::hasColumn('patients', 'allergy_status')) {
                $table->string('allergy_status', 20)->nullable()->after('allergies');
            }
            if (! Schema::hasColumn('patients', 'allergies_verified_at')) {
                $table->timestamp('allergies_verified_at')->nullable()->after('allergy_status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            foreach (['allergies_verified_at', 'allergy_status'] as $c) {
                if (Schema::hasColumn('patients', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
