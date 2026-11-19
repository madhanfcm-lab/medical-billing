<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The client website now lives in a separate project, so the columns that only it read are dropped from branches and doctors.
 * Kept: doctors.qualifications (printed on prescriptions and consultation documents). Every step checks first, so it is safe to
 * run on a database that is already clean. down() puts the columns (empty) and the unique index back.
 */
return new class extends Migration
{
    private const BRANCH_COLUMNS = [
        'photo_path', 'landmark', 'maps_url', 'hours', 'facilities', 'whatsapp', 'show_on_website',
        'slug', 'latitude', 'longitude', 'seo_title', 'seo_description', 'about', 'areas',
    ];

    private const DOCTOR_COLUMNS = ['languages', 'bio', 'experience_years', 'photo_path', 'show_on_website', 'website_order'];

    private const SLUG_INDEX = 'branches_organization_id_slug_unique';

    public function up(): void
    {
        if (Schema::hasIndex('branches', self::SLUG_INDEX)) {
            Schema::table('branches', fn (Blueprint $table) => $table->dropUnique(self::SLUG_INDEX));
        }

        $this->dropColumns('branches', self::BRANCH_COLUMNS);
        $this->dropColumns('doctors', self::DOCTOR_COLUMNS);
    }

    public function down(): void
    {
        $add = fn (string $column) => ! Schema::hasColumn('branches', $column);

        Schema::table('branches', function (Blueprint $table) use ($add) {
            $add('photo_path') && $table->string('photo_path')->nullable();
            $add('landmark') && $table->string('landmark', 200)->nullable();
            $add('maps_url') && $table->string('maps_url', 500)->nullable();
            $add('hours') && $table->json('hours')->nullable();
            $add('facilities') && $table->json('facilities')->nullable();
            $add('whatsapp') && $table->string('whatsapp', 20)->nullable();
            $add('show_on_website') && $table->boolean('show_on_website')->default(true);
            $add('slug') && $table->string('slug', 120)->nullable();
            $add('latitude') && $table->decimal('latitude', 10, 7)->nullable();
            $add('longitude') && $table->decimal('longitude', 10, 7)->nullable();
            $add('seo_title') && $table->string('seo_title', 80)->nullable();
            $add('seo_description') && $table->string('seo_description', 180)->nullable();
            $add('about') && $table->text('about')->nullable();
            $add('areas') && $table->string('areas', 300)->nullable();
        });

        if (Schema::hasColumn('branches', 'slug') && ! Schema::hasIndex('branches', self::SLUG_INDEX)) {
            Schema::table('branches', fn (Blueprint $table) => $table->unique(['organization_id', 'slug']));
        }

        $addDoctor = fn (string $column) => ! Schema::hasColumn('doctors', $column);

        Schema::table('doctors', function (Blueprint $table) use ($addDoctor) {
            $addDoctor('languages') && $table->string('languages', 120)->nullable();
            $addDoctor('bio') && $table->text('bio')->nullable();
            $addDoctor('experience_years') && $table->unsignedSmallInteger('experience_years')->nullable();
            $addDoctor('photo_path') && $table->string('photo_path')->nullable();
            $addDoctor('show_on_website') && $table->boolean('show_on_website')->default(false);
            $addDoctor('website_order') && $table->unsignedSmallInteger('website_order')->default(0);
        });
    }

    /** @param list<string> $columns */
    private function dropColumns(string $tableName, array $columns): void
    {
        $existing = array_values(array_filter($columns, fn (string $column) => Schema::hasColumn($tableName, $column)));
        if ($existing !== []) {
            Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
