<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the public website shows about each doctor and branch comes from the doctors and branches themselves.
        Schema::table('doctors', function (Blueprint $table) {
            $table->string('qualifications', 200)->nullable();
            $table->text('bio')->nullable();
            $table->unsignedSmallInteger('experience_years')->nullable();
            $table->string('photo_path')->nullable();
            $table->boolean('show_on_website')->default(false);
            $table->unsignedSmallInteger('website_order')->default(0);
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->string('photo_path')->nullable();
            $table->string('landmark', 200)->nullable();
            $table->string('maps_url', 500)->nullable();
            $table->json('hours')->nullable();            // [{"days": "Monday – Saturday", "time": "9:30 AM – 9:00 PM"}, …]
            $table->json('facilities')->nullable();       // ["Digital X-ray", …]
            $table->string('whatsapp', 20)->nullable();
            $table->boolean('show_on_website')->default(true);
        });

        // The treatment pages of the website, written and ordered by the clinic.
        Schema::create('website_treatments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('slug', 80);
            $table->string('title', 120);
            $table->string('icon', 40)->default('bi-heart-pulse');
            $table->string('tag', 40)->nullable();
            $table->string('summary', 300);
            $table->text('body')->nullable();
            $table->json('benefits')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'slug']);
        });

        // The clinic's own photographs for the gallery.
        Schema::create('website_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('path');
            $table->string('caption', 160)->nullable();
            $table->string('category', 20)->default('clinic');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Every question that comes in (the website form, a phone call, a walk-in) before it becomes a patient or an appointment.
        Schema::create('enquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('phone', 10);
            $table->string('email', 120)->nullable();
            $table->string('treatment', 150)->nullable();
            $table->date('preferred_date')->nullable();
            $table->string('time_slot', 60)->nullable();
            $table->string('message', 1000)->nullable();
            $table->string('source', 20)->default('website');                    // website, phone, whatsapp, walk_in
            $table->string('status', 15)->default('new');                       // new, contacted, booked, closed
            $table->text('notes')->nullable();
            $table->timestamp('contacted_at')->nullable();
            $table->foreignId('contacted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('closed_reason', 200)->nullable();
            $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'created_at']);
            $table->index('phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enquiries');
        Schema::dropIfExists('website_photos');
        Schema::dropIfExists('website_treatments');
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn(['photo_path', 'landmark', 'maps_url', 'hours', 'facilities', 'whatsapp', 'show_on_website']));
        Schema::table('doctors', fn (Blueprint $table) => $table->dropColumn(['qualifications', 'bio', 'experience_years', 'photo_path', 'show_on_website', 'website_order']));
    }
};
