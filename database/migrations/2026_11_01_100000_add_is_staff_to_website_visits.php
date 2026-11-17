<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Visits by signed-in staff (the owner checking their own site) are kept but counted separately.
        Schema::table('website_visits', function (Blueprint $table) {
            $table->boolean('is_staff')->default(false)->after('is_bot');
        });
    }

    public function down(): void
    {
        Schema::table('website_visits', fn (Blueprint $table) => $table->dropColumn('is_staff'));
    }
};
