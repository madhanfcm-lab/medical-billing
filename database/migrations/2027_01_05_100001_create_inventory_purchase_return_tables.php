<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A return of goods to a supplier against one received purchase. Additive: nothing existing is changed.
        Schema::create('inventory_purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_id')->constrained('inventory_purchases')->restrictOnDelete();
            $table->string('return_number', 30);
            $table->date('return_date');
            $table->string('credit_note_no', 60)->nullable();          // the supplier's credit note: information only (no accounts payable here)
            $table->string('reason', 255);
            $table->string('notes', 500)->nullable();
            $table->decimal('credit_value', 14, 2)->default(0);        // what the supplier credits: quantity x the purchase line cost
            $table->decimal('carrying_value', 14, 2)->default(0);      // what the stock was worth leaving the shelf (current moving average)
            $table->decimal('price_difference', 14, 2)->default(0);    // credit - carrying; positive = gain, negative = loss
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'return_number']);
            $table->index(['branch_id', 'return_date']);
        });

        Schema::create('inventory_purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_id')->constrained('inventory_purchase_returns')->cascadeOnDelete();
            $table->foreignId('purchase_item_id')->constrained('inventory_purchase_items')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_cost', 12, 2);                       // the purchase line's cost
            $table->decimal('credit_value', 14, 2);
            $table->decimal('carrying_value', 14, 2);
            $table->decimal('price_difference', 14, 2);
        });
    }

    public function down(): void
    {
        // Everything recorded in these tables after go-live is lost: after real use, restore a backup instead (PLAN 9b).
        Schema::dropIfExists('inventory_purchase_return_items');
        Schema::dropIfExists('inventory_purchase_returns');
    }
};
