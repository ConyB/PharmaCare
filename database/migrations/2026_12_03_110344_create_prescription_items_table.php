<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. DATABASE_DESIGN.md section 23 (L14, plan D23): one row per prescribed medicine. Recording or
     * editing a prescription never touches stock; the quantity is what the dispensing sale will sell. An edit of a Pending
     * or Processing prescription replaces its items (PrescriptionService); the items of a Dispensed or Cancelled
     * prescription never change. The foreign keys are restrictive, with no cascade: the items are removed only by that
     * edit, never by deleting a prescription or a medicine.
     *
     * A medicine appears once per prescription (the frozen rule). Validation refuses a duplicate first; the unique index
     * is the last word, and PrescriptionService turns a violation into the frozen message, never a 500.
     */
    public function up(): void
    {
        Schema::create('prescription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prescription_id')->constrained()->restrictOnDelete();
            $table->foreignId('medicine_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('dosage_instructions', 255)->nullable();
            $table->string('duration', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            // Also serves the prescription_id foreign key (the items of one prescription).
            $table->unique(['prescription_id', 'medicine_id'], 'prescription_items_medicine_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('prescription_items');
    }
};
