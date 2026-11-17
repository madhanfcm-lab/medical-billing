<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A salary structure is a dated version: the one with the latest effective_from on or before the payroll month applies.
        Schema::create('payroll_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('effective_from');
            $table->decimal('basic_salary', 12, 2);
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'effective_from']);
            $table->index(['organization_id', 'branch_id']);
        });

        Schema::create('payroll_structure_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_structure_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('kind', 12);                       // earning | deduction
            $table->string('calc_type', 20);                  // fixed | percent_of_basic
            $table->decimal('value', 12, 2);                  // rupees, or a percentage
            $table->boolean('prorate')->default(true);        // fixed amounts only: scale by payable days
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_structure_lines');
        Schema::dropIfExists('payroll_structures');
    }
};
