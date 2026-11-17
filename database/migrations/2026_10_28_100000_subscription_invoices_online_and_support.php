<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every subscription payment gets an invoice: numbered, with the period it pays for.
        Schema::table('organization_payments', function (Blueprint $table) {
            $table->string('invoice_number', 30)->nullable()->unique();
            $table->date('covers_from')->nullable();
            $table->string('source', 12)->default('manual');                      // manual (you recorded it) or online
            $table->decimal('gst_percent', 5, 2)->default(0);                     // snapshot: the amount received includes this GST
            $table->string('gateway_payment_id', 60)->nullable()->unique();       // Razorpay payment id, so a payment is never counted twice
        });

        // One running invoice series for the platform owner (not per customer).
        Schema::create('platform_sequences', function (Blueprint $table) {
            $table->string('type', 30);
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->primary(['type', 'year']);
        });

        // A payment started online: created before the customer pays, completed when the gateway confirms it.
        Schema::create('subscription_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('gateway_order_id', 60)->unique();
            $table->unsignedSmallInteger('months');
            $table->decimal('amount', 12, 2);
            $table->string('status', 12)->default('created');                     // created, paid, failed
            $table->string('gateway_payment_id', 60)->nullable();
            $table->foreignId('organization_payment_id')->nullable()->constrained('organization_payments')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Each clinic can have its own web address: clinicname.yourdomain.com
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('subdomain', 40)->nullable()->unique();
        });

        // When the platform owner works inside a clinic to help, the clinic's own audit trail says so.
        Schema::table('activity_logs', fn (Blueprint $table) => $table->foreignId('impersonated_by')->nullable()->constrained('users')->nullOnDelete());

        // Everyone who exists today counts as verified; only new self-sign-ups need to confirm their e-mail.
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('activity_logs', fn (Blueprint $table) => $table->dropConstrainedForeignId('impersonated_by'));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('subdomain'));
        Schema::dropIfExists('subscription_orders');
        Schema::dropIfExists('platform_sequences');
        Schema::table('organization_payments', fn (Blueprint $table) => $table->dropColumn(['invoice_number', 'covers_from', 'source', 'gst_percent', 'gateway_payment_id']));
    }
};
