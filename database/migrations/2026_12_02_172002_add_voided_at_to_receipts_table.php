<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. L12B (plan D21, DATABASE_DESIGN.md section 27): a cancelled sale's receipt is voided, never
     * deleted, and its number is never reused. voided_at is the cancellation time, set in the same transaction by
     * Receipt::markVoided() (called only by SaleCancellationService). Who cancelled and why is stored on the sale. A CHECK
     * cannot look at the sales table, so "voided exactly when the sale is Cancelled" is kept by the service and checked by
     * scripts/concurrency-check.php (the L20 rule).
     */
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->timestamp('voided_at')->nullable()->after('issued_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropColumn('voided_at');
        });
    }
};
