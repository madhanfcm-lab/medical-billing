<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The cached balance of one item in one branch. Written only by InventoryStockService, under a row lock;
        // quantity always equals the sum of that item's movements in that branch, and value (money held) the sum of their value_change.
        Schema::create('inventory_stocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->decimal('quantity', 14, 3)->default(0);
            $table->decimal('value', 14, 2)->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'item_id']);
        });

        // A lot of an item in a branch (only for items that track batches or expiry).
        Schema::create('inventory_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->string('batch_no', 60)->nullable();
            $table->date('expiry_date')->nullable();
            $table->decimal('quantity', 14, 3)->default(0);
            $table->timestamps();

            $table->index(['branch_id', 'item_id', 'batch_no']);
            $table->index(['branch_id', 'expiry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_batches');
        Schema::dropIfExists('inventory_stocks');
    }
};
