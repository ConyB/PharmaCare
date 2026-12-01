<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. DATABASE_DESIGN.md section 20: the inventory ledger. One row per stock change, written in the
     * same transaction as the change, never edited or deleted. quantity is the absolute amount; direction says IN or
     * OUT. The movement's branch and organization are the source transaction's, never the user's current branch.
     *
     * Created before receipts although section 52 lists it after them: it refers only to organizations, branches,
     * medicines, medicine_batches and users, so the order is still dependency-safe. Every foreign key is restrictive.
     * Only the foreign-key indexes exist now: L10 never reads movements on a page. L11 adds the ledger indexes
     * (for example organization_id + branch_id + occurred_at, movement_type, reference_number) with its queries.
     */
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('medicine_id')->constrained()->restrictOnDelete();
            $table->foreignId('medicine_batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('movement_type', 40);
            $table->string('direction', 10);
            $table->unsignedInteger('quantity');
            $table->string('reference_type', 50)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_number', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
