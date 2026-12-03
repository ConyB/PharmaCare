<?php

namespace Database\Factories;

use App\Enums\PrescriptionStatus;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test prescriptions only (never real or prototype data): a Pending walk-in / unlinked prescription dated today
 * (Africa/Kampala), recorded by a Pharmacist of its branch, with no items until withItems() is used. The reference is a
 * test value; real PRE- numbers come from ReferenceNumberService. The status states set only the column: a real
 * Dispensed prescription has a Completed sale made by SaleCheckoutService.
 *
 * @extends Factory<Prescription>
 */
class PrescriptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'branch_id' => fn (array $attributes) => Branch::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'customer_id' => null,
            'created_by' => fn (array $attributes) => User::factory()->pharmacist()->create(['organization_id' => $attributes['organization_id'], 'branch_id' => $attributes['branch_id']])->id,
            'prescription_reference' => 'PRE-'.now()->format('Y').'-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT),
            'prescriber_name' => 'Dr. '.fake()->lastName(),
            'prescription_date' => now('Africa/Kampala')->toDateString(),
            'status' => PrescriptionStatus::Pending,
            'notes' => null,
        ];
    }

    public function processing(): static
    {
        return $this->state(['status' => PrescriptionStatus::Processing]);
    }

    public function dispensed(): static
    {
        return $this->state(['status' => PrescriptionStatus::Dispensed]);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => PrescriptionStatus::Cancelled]);
    }

    /**
     * Gives the prescription items: one per quantity, each a new Active medicine of the same organization.
     *
     * @param  list<int>  $quantities
     */
    public function withItems(array $quantities = [2]): static
    {
        return $this->afterCreating(function (Prescription $prescription) use ($quantities): void {
            foreach ($quantities as $quantity) {
                PrescriptionItem::factory()->create([
                    'prescription_id' => $prescription->id,
                    'medicine_id' => Medicine::factory()->create(['organization_id' => $prescription->organization_id])->id,
                    'quantity' => $quantity,
                ]);
            }
        });
    }
}
