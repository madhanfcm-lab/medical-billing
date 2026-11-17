<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lets the treatments page be filtered and the menu grouped (General, Cosmetic, Restorative, Orthodontics, Kids, Emergency).
        Schema::table('website_treatments', function (Blueprint $table) {
            $table->string('category', 30)->nullable()->after('tag');
        });
    }

    public function down(): void
    {
        Schema::table('website_treatments', fn (Blueprint $table) => $table->dropColumn('category'));
    }
};
