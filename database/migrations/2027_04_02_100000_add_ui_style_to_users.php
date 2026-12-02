<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each staff user can choose a visual style (public/css/themes.css). It is a personal display preference, not a clinic setting,
 * so it lives on the user (the settings table is per clinic). Additive and nullable: NULL means "no choice made", which shows the
 * original design. Nothing is read or changed in any existing row.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'ui_style')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('ui_style', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        // Left in place on purpose (a display preference; dropping it would lose users' choices).
    }
};
