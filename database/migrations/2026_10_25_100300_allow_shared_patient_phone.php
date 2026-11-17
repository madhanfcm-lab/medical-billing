<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A family often shares one mobile number, so several patients may have the same phone (still searchable, so indexed).
        Schema::table('patients', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->index('phone');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex(['phone']);
            $table->unique('phone');
        });
    }
};
