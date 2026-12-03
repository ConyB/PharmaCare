<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. DATABASE_DESIGN.md section 24 (L14, plan D23): the prescription a sale dispensed, NULL for a
     * normal sale. Set only by SaleCheckoutService when it dispenses a prescription, in the sale's own insert; never
     * changed afterwards (a sale is history). The key is restrictive: a dispensed prescription is never deleted.
     *
     * sales_prescription_index serves the "exactly once" check (is there a Completed sale of this prescription?), read as
     * a locking read inside the dispensing transaction, and the prescription's sale card (and the foreign key).
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('prescription_id')->nullable()->after('user_id');
            $table->index(['prescription_id', 'status'], 'sales_prescription_index');
            $table->foreign('prescription_id')->references('id')->on('prescriptions')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropForeign(['prescription_id']);
            $table->dropIndex('sales_prescription_index');
            $table->dropColumn('prescription_id');
        });
    }
};
