<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Demo requests from the product website. Platform-level data: no organization, never shown to a clinic. */
    public function up(): void
    {
        Schema::create('demo_requests', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('clinic_name', 150);
            $table->string('email', 190);
            $table->string('phone', 30)->nullable();
            $table->string('specialty', 40)->nullable();
            $table->unsignedSmallInteger('branches')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('notified_at')->nullable();   // set when the notification e-mail was handed to the mailer
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_requests');
    }
};
