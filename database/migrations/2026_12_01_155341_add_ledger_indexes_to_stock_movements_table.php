<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The Stock Movements ledger indexes (L11A, plan D18), only those its queries use:
     *
     *   ledger  (organization_id, branch_id, occurred_at)    the page (newest first: InnoDB adds the id to the index, so
     *                                                        "occurred_at DESC, id DESC" needs no sort), the date presets,
     *                                                        From / To and the search
     *   type    (organization_id, branch_id, movement_type)  the Movement Type options (read from the index alone) and
     *                                                        the type filter
     *
     * No reference_number index: the ledger searches it with LIKE '%...%', which cannot use one. L11B adds one with the
     * ADJ- sequence query if that query needs it. Neither index is unique, and nothing takes a locking read on this table,
     * so the inserts of receiving wait for nothing new.
     */
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->index(['organization_id', 'branch_id', 'occurred_at'], 'stock_movements_ledger_index');
            $table->index(['organization_id', 'branch_id', 'movement_type'], 'stock_movements_type_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex('stock_movements_ledger_index');
            $table->dropIndex('stock_movements_type_index');
        });
    }
};
