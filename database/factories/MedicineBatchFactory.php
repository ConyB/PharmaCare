<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test batches only (never real or prototype data). The branch and the medicine belong to the batch's organization. A
 * batch made here has no purchase line or supplier (like a future opening-stock batch) unless the test gives them.
 *
 * @extends Factory<MedicineBatch>
 */
class MedicineBatchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'branch_id' => fn (array $attributes) => Branch::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'medicine_id' => fn (array $attributes) => Medicine::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'purchase_item_id' => null,
            'supplier_id' => null,
            'batch_number' => 'TEST-'.fake()->unique()->numberBetween(1, 999999),
            'quantity_received' => 50,
            'quantity_remaining' => 50,
            'purchase_cost' => '1000.00',
            'manufacture_date' => null,
            'expiry_date' => now()->addYear()->toDateString(),
            'received_date' => now()->toDateString(),
        ];
    }

    /** Expired yesterday (still physical stock until written off). */
    public function expired(): static
    {
        return $this->state(['expiry_date' => now()->subDay()->toDateString()]);
    }

    /** Nothing left (depleted), with what was received kept. */
    public function depleted(): static
    {
        return $this->state(['quantity_remaining' => 0]);
    }

    public function expiringIn(int $days): static
    {
        return $this->state(['expiry_date' => now()->addDays($days)->toDateString()]);
    }
}
