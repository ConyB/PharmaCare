<?php

namespace Database\Factories;

use App\Models\Receipt;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test receipts only. The organization, branch, issuer and time are the sale's, as the checkout writes them. The receipt
 * of a Cancelled sale is voided at the sale's cancellation time, as SaleCancellationService does (L12B).
 *
 * @extends Factory<Receipt>
 */
class ReceiptFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $sale = fn (array $attributes): Sale => Sale::query()->findOrFail($attributes['sale_id']);

        return [
            'sale_id' => Sale::factory(),
            'organization_id' => fn (array $attributes) => $sale($attributes)->organization_id,
            'branch_id' => fn (array $attributes) => $sale($attributes)->branch_id,
            'receipt_number' => 'RCP-'.now()->format('Y').'-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT),
            'issued_by' => fn (array $attributes) => $sale($attributes)->user_id,
            'issued_at' => fn (array $attributes) => $sale($attributes)->sale_date,
            'voided_at' => fn (array $attributes) => $sale($attributes)->cancelled_at,
        ];
    }
}
