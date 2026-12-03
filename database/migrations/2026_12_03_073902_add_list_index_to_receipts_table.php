<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. L13 (plan D22, DATABASE_DESIGN.md section 27): the Receipts list reads the active branch's
     * receipts newest first. With this index the Administrator's and the Pharmacist's first page is a backward scan of
     * ten entries with no sort; a Cashier's list is driven by the optimizer from sales_user_history_index or from this
     * index, whichever is cheaper (EXPLAIN in plan D22), so no index hint is needed. It changes no lock: no L13 code
     * writes a receipt, and the checkout only inserts one.
     */
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->index(['organization_id', 'branch_id', 'issued_at'], 'receipts_list_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropIndex('receipts_list_index');
        });
    }
};
