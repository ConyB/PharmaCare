<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. DATABASE_DESIGN.md section 18: the physical stock of a medicine in ONE branch. Created only by
     * receiving (L10) and, later, the approved adjustment workflow (L11). quantity_remaining is the authoritative balance
     * and is unsigned, so it can never go below zero. Batch state (expired, depleted) is derived, never stored.
     *
     * Every foreign key is restrictive: a batch is history and is never deleted with its medicine, branch, supplier or
     * purchase line. There is NO unique index (plan D17, decision 1): the same lot may arrive twice and each delivery
     * is its own row; the lot rule is checked by PurchaseService under a lock.
     */
    public function up(): void
    {
        Schema::create('medicine_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('medicine_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('batch_number', 100);
            $table->unsignedInteger('quantity_received');
            $table->unsignedInteger('quantity_remaining');
            $table->decimal('purchase_cost', 15, 2);
            $table->date('manufacture_date')->nullable();
            $table->date('expiry_date');
            $table->date('received_date');
            $table->timestamps();

            // Medicine Details (the branch's batches of one medicine by expiry, their count and the nearest valid expiry);
            // L11 stock and L12 FEFO read the same shape. It also serves the organization_id foreign key.
            $table->index(['organization_id', 'branch_id', 'medicine_id', 'expiry_date'], 'medicine_batches_stock_index');

            // The lot check at receiving: the organization's batches of one medicine with one batch number, any branch.
            $table->index(['organization_id', 'medicine_id', 'batch_number'], 'medicine_batches_lot_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('medicine_batches');
    }
};
