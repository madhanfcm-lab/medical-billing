<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->date('paid_until')->nullable();                                  // covered up to and including this day
            $table->decimal('price_per_branch', 10, 2)->nullable();                  // per month; blank = the default price
            $table->unsignedSmallInteger('grace_days')->default(7);                  // after it lapses: a banner, then read-only
        });

        Schema::table('users', fn (Blueprint $table) => $table->timestamp('last_login_at')->nullable());

        // What each customer has paid you. Not tied to any clinic's own data, only to the customer.
        Schema::create('organization_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('paid_on');
            $table->string('mode', 20);
            $table->string('reference', 100)->nullable();
            $table->unsignedSmallInteger('months');
            $table->date('previous_paid_until')->nullable();                         // so the latest payment can be undone
            $table->date('new_paid_until');
            $table->string('notes', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'paid_on']);
        });

        // Everything the platform owner does to a customer (limits, suspensions, passwords, payments).
        Schema::create('platform_activity', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40);
            $table->string('description', 255);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['organization_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_activity');
        Schema::dropIfExists('organization_payments');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('last_login_at'));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn(['paid_until', 'price_per_branch', 'grace_days']));
    }
};
