<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->date('period_month');                      // the 1st of the salary month
            $table->string('status', 12)->index();
            $table->unsignedSmallInteger('employee_count')->default(0);
            $table->decimal('total_gross', 14, 2)->default(0);
            $table->decimal('total_deductions', 14, 2)->default(0);
            $table->decimal('total_net', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['organization_id', 'branch_id', 'period_month']);
        });

        Schema::create('payroll_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('payroll_run_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('payroll_structure_id')->nullable()->constrained()->nullOnDelete();
            $table->date('period_month');
            $table->string('status', 12)->index();
            // 1 while this entry is the live payroll for the employee and month, NULL once reversed: the unique key below
            // is what makes a duplicate impossible, and NULL lets a reversed month be generated again.
            $table->unsignedTinyInteger('active_key')->nullable()->default(1);
            // attendance snapshot
            $table->unsignedSmallInteger('period_days');
            $table->unsignedSmallInteger('payable_window_days');   // days of the month on or after the joining date
            $table->unsignedSmallInteger('present_days')->default(0);
            $table->unsignedSmallInteger('half_days')->default(0);
            $table->unsignedSmallInteger('leave_days')->default(0);
            $table->unsignedSmallInteger('absent_days')->default(0);
            $table->unsignedSmallInteger('unmarked_days')->default(0);
            $table->decimal('payable_days', 5, 1);
            // money snapshot
            $table->decimal('basic_salary', 12, 2);
            $table->decimal('earned_basic', 12, 2);
            $table->decimal('total_earnings', 12, 2);          // gross, including the earned basic
            $table->decimal('total_deductions', 12, 2);
            $table->decimal('net_pay', 12, 2);
            $table->string('notes')->nullable();
            // payment: the money itself is a row in salary_payments (no second ledger)
            $table->foreignId('salary_payment_id')->nullable()->constrained('salary_payments')->restrictOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'period_month', 'active_key'], 'payroll_entries_one_live_per_month');
            $table->index(['organization_id', 'branch_id', 'period_month']);
        });

        Schema::create('payroll_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_entry_id')->constrained()->restrictOnDelete();
            $table->string('source', 12);                      // structure | adjustment
            $table->string('name', 100);
            $table->string('kind', 12);
            $table->string('calc_type', 20);
            $table->decimal('rate', 12, 2);                    // the structure value (amount or %) this line came from
            $table->decimal('amount', 12, 2);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_entry_lines');
        Schema::dropIfExists('payroll_entries');
        Schema::dropIfExists('payroll_runs');
    }
};
