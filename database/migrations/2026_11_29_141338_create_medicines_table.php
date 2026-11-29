<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. DATABASE_DESIGN.md section 14: the organization-wide medicine catalog.
     * Batch number, expiry, stock, cost and quantities do NOT belong here (they live on batches, from L10).
     */
    public function up(): void
    {
        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('medicine_category_id')->constrained('medicine_categories')->restrictOnDelete();
            $table->string('name', 180)->index();
            $table->string('generic_name', 180)->nullable()->index();
            // Nullable in the design; the Add form and the CSV import still require them (MedicineFieldRules).
            $table->string('dosage_form', 80)->nullable();
            $table->string('strength', 80)->nullable();
            $table->string('unit', 50);
            $table->decimal('selling_price', 15, 2);
            $table->unsignedInteger('reorder_level');
            $table->text('description')->nullable();
            $table->string('status', 20)->index();
            $table->timestamps();

            // Deliberately NO unique index: a duplicate is the same name, strength and dosage form, which is
            // checked by validation under a lock (MedicineService), as decided for L5.
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('medicines');
    }
};
