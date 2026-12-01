<?php

namespace Database\Factories;

use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test purchase lines only. The medicine belongs to the purchase's organization. line_total is quantity x unit cost.
 *
 * @extends Factory<PurchaseItem>
 */
class PurchaseItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_id' => Purchase::factory(),
            'medicine_id' => fn (array $attributes) => Medicine::factory()->create([
                'organization_id' => Purchase::query()->whereKey($attributes['purchase_id'])->value('organization_id'),
            ])->id,
            'quantity_ordered' => 2,
            'quantity_received' => 0,
            'unit_cost' => '1000.00',
            'line_total' => '2000.00',
        ];
    }
}
