<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. DATABASE_DESIGN.md section 24: one row per sale, written only by SaleCheckoutService (L12, plan
     * D20) in the same transaction as its items, allocations, movements and receipt. The branch is fixed at creation.
     * There is NO discount column and no Refunded status (sales.status is Completed / Cancelled; L12 writes only
     * Completed, cancellation is L12B). Walk-in sales have customer_id NULL.
     *
     * prescription_id is left out on purpose (plan D20): the prescriptions table does not exist until L14, which adds the
     * column together with its foreign key. notes is the approved column; the frozen POS has no notes field, so L12 never
     * writes it. Every foreign key is restrictive: a sale is history and is never deleted with its customer, user or
     * branch (they are deactivated).
     */
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('sale_reference', 80);
            $table->timestamp('sale_date');
            $table->decimal('subtotal', 15, 2);
            $table->decimal('total_amount', 15, 2);
            $table->string('payment_method', 30);
            $table->decimal('amount_paid', 15, 2);
            $table->decimal('change_amount', 15, 2);
            $table->string('status', 30);
            $table->text('notes')->nullable();
            $table->timestamps();

            // SAL- numbers are unique per organization; the SAL sequence query reads this index (and it serves the
            // organization_id foreign key).
            $table->unique(['organization_id', 'sale_reference'], 'sales_reference_unique');

            // Sales History of the Administrator and the Pharmacist: the active branch, newest first, date presets.
            $table->index(['organization_id', 'branch_id', 'sale_date'], 'sales_history_index');

            // The Cashier's own sales (Sales History, the customer figures).
            $table->index(['organization_id', 'branch_id', 'user_id', 'sale_date'], 'sales_user_history_index');

            // The Customers figures and the customer's sales table (and the customer_id foreign key).
            $table->index(['customer_id', 'status', 'sale_date'], 'sales_customer_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
