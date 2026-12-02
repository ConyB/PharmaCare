<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. DATABASE_DESIGN.md section 27: one receipt per sale, created inside the checkout transaction
     * (L12, plan D20 decision 2) with the sale's organization and branch. The Receipts list, the receipt page and the
     * print layout are L13, which also adds the (organization_id, branch_id, issued_at) index with its list query.
     * Created after stock_movements although section 52 lists it before; it refers only to organizations, branches,
     * sales and users, so the order is still dependency-safe. Every foreign key is restrictive.
     */
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('sale_id')->constrained()->restrictOnDelete();
            $table->string('receipt_number', 80);
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('issued_at');
            $table->timestamps();

            // RCP- numbers are unique per organization; the RCP sequence query reads this index.
            $table->unique(['organization_id', 'receipt_number'], 'receipts_number_unique');

            // One receipt per sale in the MVP (it also serves the sale_id foreign key).
            $table->unique('sale_id', 'receipts_sale_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('receipts');
    }
};
