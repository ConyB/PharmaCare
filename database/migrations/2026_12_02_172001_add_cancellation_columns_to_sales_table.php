<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. L12B sale cancellation (plan D21, DATABASE_DESIGN.md section 24): who cancelled a sale, when and
     * why, stored ONCE on the sale (the receipt only records that it was voided). All four columns are NULL while the sale
     * is Completed; cancelled_by, cancelled_at and the reason are set when it is Cancelled. sales.notes is not used for
     * cancellation. Written only by Sale::markCancelled(), called only by SaleCancellationService.
     *
     * The CHECK constraint makes the database itself refuse a half-cancelled sale (MySQL 8.4 accepts it next to the
     * restrictive foreign key on cancelled_by; only CASCADE / SET NULL actions are forbidden on a checked column). It also
     * limits status to the two approved values and the reason to the fixed list (App\Enums\SaleCancellationReason).
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('cancelled_by')->nullable()->after('status')->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable()->after('cancelled_by');
            $table->string('cancellation_reason', 40)->nullable()->after('cancelled_at');
            $table->text('cancellation_note')->nullable()->after('cancellation_reason');
        });

        DB::statement("ALTER TABLE sales ADD CONSTRAINT sales_cancellation_check CHECK (
            (status = 'Completed' AND cancelled_by IS NULL AND cancelled_at IS NULL
                AND cancellation_reason IS NULL AND cancellation_note IS NULL)
            OR
            (status = 'Cancelled' AND cancelled_by IS NOT NULL AND cancelled_at IS NOT NULL
                AND cancellation_reason IN ('Wrong item or quantity', 'Duplicate sale', 'Payment not received', 'Other'))
        )");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE sales DROP CHECK sales_cancellation_check');

        Schema::table('sales', function (Blueprint $table) {
            $table->dropForeign(['cancelled_by']);
            $table->dropColumn(['cancelled_by', 'cancelled_at', 'cancellation_reason', 'cancellation_note']);
        });
    }
};
