<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Categories are shared by the whole clinic (organization), like services and doctors.
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('slug', 120);
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'slug']);
        });

        // A template that generates an expense every week / month / quarter / year.
        Schema::create('expense_recurrings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->string('title', 150);
            $table->string('payee', 150)->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('payment_method', 20);
            $table->string('description', 500)->nullable();
            $table->string('frequency', 20);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->unsignedInteger('generated_count')->default(0);   // occurrences handled so far; the next one is start_date + generated_count periods
            $table->date('next_due_date')->nullable();                // null once the end date has passed
            $table->date('last_generated_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'next_due_date']);
            $table->index(['organization_id', 'branch_id']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->date('expense_date');
            $table->decimal('amount', 12, 2);
            $table->string('payment_method', 20);
            $table->string('payee', 150)->nullable();
            $table->string('reference_no', 100)->nullable();
            $table->string('description', 500)->nullable();

            // approval workflow: draft -> submitted -> approved | rejected (rejected goes back to editing)
            $table->string('status', 20)->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_note', 255)->nullable();

            // receipt on the private disk (never a public URL)
            $table->string('receipt_path', 255)->nullable();
            $table->string('receipt_name', 150)->nullable();
            $table->string('receipt_mime', 100)->nullable();
            $table->unsignedInteger('receipt_size')->nullable();

            $table->foreignId('expense_recurring_id')->nullable()->constrained('expense_recurrings')->restrictOnDelete();

            // optional generic link to the record this expense came from (e.g. an inventory purchase added by a later module)
            $table->string('source_type', 50)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // one expense per recurring occurrence: makes generation idempotent even under a race
            $table->unique(['expense_recurring_id', 'expense_date'], 'expenses_recurring_occurrence_unique');
            $table->index(['branch_id', 'status', 'expense_date']);
            $table->index(['organization_id', 'expense_date']);
            $table->index(['expense_category_id', 'expense_date']);
            $table->index(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_recurrings');
        Schema::dropIfExists('expense_categories');
    }
};
