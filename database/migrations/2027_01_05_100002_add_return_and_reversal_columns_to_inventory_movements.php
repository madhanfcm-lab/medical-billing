<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->foreignId('return_id')->nullable()->constrained('inventory_purchase_returns')->restrictOnDelete();
            $table->decimal('credit_value', 14, 2)->nullable();       // purchase_return rows: the supplier's credit for this row
            $table->decimal('price_difference', 14, 2)->nullable();   // purchase_return rows: credit - carrying value (+ gain / - loss)
            // A usage_reversal points at the usage row it undoes; UNIQUE so a usage row is reversed once even if two requests race.
            $table->unsignedBigInteger('reversal_of_id')->nullable()->unique();
            $table->index(['organization_id', 'occurred_on', 'type'], 'inv_mov_org_date_type');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropIndex('inv_mov_org_date_type');
            $table->dropUnique(['reversal_of_id']);
            $table->dropForeign(['return_id']);
            $table->dropColumn(['return_id', 'credit_value', 'price_difference', 'reversal_of_id']);
        });
    }
};
