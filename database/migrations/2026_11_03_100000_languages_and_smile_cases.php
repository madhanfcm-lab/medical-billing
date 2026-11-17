<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctors', function (Blueprint $table) {
            $table->string('languages', 120)->nullable()->after('qualifications');
        });

        // Before-and-after smiles for the website. Only shown with the patient's written consent, which the admin ticks when adding one.
        Schema::create('website_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('treatment', 120)->nullable();
            $table->string('before_path');
            $table->string('after_path');
            $table->string('note', 200)->nullable();
            $table->boolean('consent_given')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_cases');
        Schema::table('doctors', fn (Blueprint $table) => $table->dropColumn('languages'));
    }
};
