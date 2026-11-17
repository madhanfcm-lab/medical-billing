<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The stock ledger: append-only. A correction is a new row, never an edit; the model refuses update and delete.
        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('inventory_batches')->restrictOnDelete();
            $table->string('type', 20);
            $table->decimal('quantity', 12, 3);          // signed: + into the branch, - out of it
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->decimal('value_change', 14, 2)->default(0);   // signed money value moved with this row
            $table->decimal('balance_after', 14, 3);     // the branch's quantity of the item after this row
            $table->date('occurred_on');
            $table->string('reason', 255)->nullable();
            $table->foreignId('purchase_id')->nullable()->constrained('inventory_purchases')->restrictOnDelete();
            $table->foreignId('transfer_id')->nullable()->constrained('inventory_transfers')->restrictOnDelete();
            $table->unsignedBigInteger('related_movement_id')->nullable();   // the other half of a transfer
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['branch_id', 'item_id', 'id']);
            $table->index(['branch_id', 'occurred_on']);
            $table->index('type');
            $table->index('related_movement_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};
