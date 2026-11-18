<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The product is English only: the per-login language choice is no longer stored.
 *
 * DESTRUCTIVE (data): the remembered language of each login is lost. No business data is touched.
 * down() re-adds both columns EMPTY; the old values are not recoverable by rolling back (restore a backup for that).
 * The original migration (2026_12_09_100001) is kept untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'locale')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('locale'));
        }
        if (Schema::hasColumn('patient_accounts', 'locale')) {
            Schema::table('patient_accounts', fn (Blueprint $t) => $t->dropColumn('locale'));
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'locale')) {
            Schema::table('users', fn (Blueprint $t) => $t->string('locale', 5)->nullable()->after('phone'));
        }
        if (! Schema::hasColumn('patient_accounts', 'locale')) {
            Schema::table('patient_accounts', fn (Blueprint $t) => $t->string('locale', 5)->nullable());
        }
    }
};
