<?php

namespace Database\Factories;

use App\Models\MedicineBatch;
use App\Models\SaleItem;
use App\Models\SaleItemBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test allocations only: the whole quantity of the line from a new batch of the line's medicine in the sale's branch.
 *
 * @extends Factory<SaleItemBatch>
 */
class SaleItemBatchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $item = fn (array $attributes): SaleItem => SaleItem::query()->with('sale')->findOrFail($attributes['sale_item_id']);

        return [
            'sale_item_id' => SaleItem::factory(),
            'medicine_batch_id' => fn (array $attributes) => MedicineBatch::factory()->create([
                'organization_id' => $item($attributes)->sale->organization_id,
                'branch_id' => $item($attributes)->sale->branch_id,
                'medicine_id' => $item($attributes)->medicine_id,
            ])->id,
            'quantity' => fn (array $attributes) => $item($attributes)->quantity,
        ];
    }
}
