<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 9: the language each login last chose (en, ta, hi). Null means "use the default (English)". Additive and nullable. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('locale', 5)->nullable()->after('phone');
        });
        Schema::table('patient_accounts', function (Blueprint $t) {
            $t->string('locale', 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('locale'));
        Schema::table('patient_accounts', fn (Blueprint $t) => $t->dropColumn('locale'));
    }
};
