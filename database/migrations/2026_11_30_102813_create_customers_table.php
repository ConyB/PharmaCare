<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. DATABASE_DESIGN.md section 21: the organization-wide customer list, shared by all branches.
     * A walk-in sale will use customer_id = NULL, so there is no walk-in row.
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 150)->index();
            $table->string('phone', 30)->nullable()->index();
            $table->string('email', 150)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->index();
            $table->timestamps();

            // Deliberately NO unique index and no duplicate check: two customers may share a name, phone or email.
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
