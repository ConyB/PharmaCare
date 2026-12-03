<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. DATABASE_DESIGN.md section 22 (L14, plan D23): one row per prescription, written only by
     * PrescriptionService (record, edit, process, cancel), by SaleCheckoutService (Dispensed, in the dispensing sale's
     * transaction) and by SaleCancellationService (back to Pending, in the cancellation's transaction). The branch is the
     * active branch at creation and never changes. customer_id is NULL for a walk-in / unlinked prescription. Every
     * foreign key is restrictive: a prescription is history and is never deleted with its customer, user or branch.
     *
     * There is no status index yet (plan D23): no L14 query reads prescriptions by status across the branch without the
     * list index in front of it. L16 adds one if the Pending Prescriptions figure needs it.
     */
    public function up(): void
    {
        Schema::create('prescriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('prescription_reference', 80);
            $table->string('prescriber_name', 150);
            $table->date('prescription_date');
            $table->string('status', 30);
            $table->text('notes')->nullable();
            $table->timestamps();

            // PRE- numbers are unique per organization; the PRE sequence query reads this index backwards (and it serves
            // the organization_id foreign key).
            $table->unique(['organization_id', 'prescription_reference'], 'prescriptions_reference_unique');

            // The Prescriptions list: the active branch, newest prescription date first, the From/To filter.
            $table->index(['organization_id', 'branch_id', 'prescription_date'], 'prescriptions_list_index');

            // A customer's Prescription History (and the customer_id foreign key).
            $table->index(['customer_id', 'prescription_date'], 'prescriptions_customer_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('prescriptions');
    }
};
