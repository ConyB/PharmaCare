<?php

namespace Database\Factories;

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Models\MedicineBatch;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test movements only. The organization, branch and medicine are the batch's, as the real workflow writes them.
 *
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $batch = fn (array $attributes): MedicineBatch => MedicineBatch::query()->findOrFail($attributes['medicine_batch_id']);

        return [
            'medicine_batch_id' => MedicineBatch::factory(),
            'organization_id' => fn (array $attributes) => $batch($attributes)->organization_id,
            'branch_id' => fn (array $attributes) => $batch($attributes)->branch_id,
            'medicine_id' => fn (array $attributes) => $batch($attributes)->medicine_id,
            'user_id' => null,
            'movement_type' => MovementType::PurchaseReceipt,
            'direction' => MovementDirection::In,
            'quantity' => fn (array $attributes) => $batch($attributes)->quantity_received,
            'reference_type' => null,
            'reference_id' => null,
            'reference_number' => null,
            'notes' => null,
            'occurred_at' => now(),
        ];
    }
}
