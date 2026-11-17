<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->string('appointment_type', 20)->nullable()->after('duration_minutes');
            // the calendar asks for one doctor's day in time order
            $table->index(['doctor_id', 'appointment_date', 'appointment_time'], 'appointments_doctor_day_time_index');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex('appointments_doctor_day_time_index');
            $table->dropColumn('appointment_type');
        });
    }
};
