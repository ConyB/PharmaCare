<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. L11B (plan D19): the index of the ADJ- sequence query (ReferenceNumberService, the highest
     * "ADJ-<year>-" number of the organization) and of the locking-read guard that checks the new number is unused.
     * Without it the query read every movement of the organization from the table rows (EXPLAIN: ref on the
     * organization_id prefix, "Using where"), while StockAdjustmentService holds the organization row FOR UPDATE.
     *
     * NOT unique: receiving writes one movement per batch, all with the same PUR- number. ADJ- numbers are kept unique by
     * the organization row FOR UPDATE (plan D18 item 7) and the guard.
     */
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->index(['organization_id', 'reference_number'], 'stock_movements_reference_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex('stock_movements_reference_index');
        });
    }
};
