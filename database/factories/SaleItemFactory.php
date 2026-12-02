<?php

namespace Database\Factories;

use App\Models\Medicine;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test sale lines only: 2 units at UGX 5,000 of a new medicine of the sale's organization. The allocation rows are made
 * separately (SaleItemBatch::factory()), so a test can also build a deliberately inconsistent line.
 *
 * @extends Factory<SaleItem>
 */
class SaleItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sale_id' => Sale::factory(),
            'medicine_id' => fn (array $attributes) => Medicine::factory()->create(['organization_id' => Sale::query()->findOrFail($attributes['sale_id'])->organization_id])->id,
            'quantity' => 2,
            'unit_price' => '5000.00',
            'line_total' => '10000.00',
        ];
    }
}
