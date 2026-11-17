<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('follow_ups', function (Blueprint $table) {
            // How the patient was last reached (phone, WhatsApp, SMS, in person), by whom, and what was said.
            $table->string('contact_mode', 20)->nullable();
            $table->timestamp('contacted_at')->nullable();
            $table->foreignId('contacted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('contact_note', 255)->nullable();
            // The appointment this follow-up turned into.
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('follow_ups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('appointment_id');
            $table->dropConstrainedForeignId('contacted_by');
            $table->dropColumn(['contact_mode', 'contacted_at', 'contact_note']);
        });
    }
};
