<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. DATABASE_DESIGN.md section 16: the purchase header. A purchase belongs to ONE branch for its whole
     * life. Every foreign key is restrictive (a purchase is never deleted with its supplier, branch or user).
     * The receiving columns (received_by, received_at) exist as designed; L9 never fills them (L10 does).
     */
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('purchase_reference', 80);
            $table->string('supplier_invoice_number', 100)->nullable()->index();
            $table->date('purchase_date')->index();
            $table->string('status', 30)->index();
            $table->decimal('subtotal', 15, 2);
            $table->decimal('total_amount', 15, 2);
            $table->text('notes')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            // References are unique within an organization (DATABASE_DESIGN.md sections 41 and 47). The same index
            // finds the next number of a sequence (ReferenceNumberService).
            $table->unique(['organization_id', 'purchase_reference']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchases');
    }
};
