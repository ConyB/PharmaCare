<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test sales only (never real or prototype data): a Completed walk-in Cash sale of UGX 10,000 with no items, made by a
 * Cashier of the sale's branch. Real sales are only ever made by SaleCheckoutService; these let list and visibility
 * tests set up history quickly. Add items with SaleItem::factory() and a receipt with withReceipt().
 *
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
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
            'user_id' => fn (array $attributes) => User::factory()->cashier()->create(['organization_id' => $attributes['organization_id'], 'branch_id' => $attributes['branch_id']])->id,
            'sale_reference' => 'SAL-'.now()->format('Y').'-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT),
            'sale_date' => now(),
            'subtotal' => '10000.00',
            'total_amount' => '10000.00',
            'payment_method' => PaymentMethod::Cash,
            'amount_paid' => '10000.00',
            'change_amount' => '0.00',
            'status' => SaleStatus::Completed,
            'notes' => null,
        ];
    }

    public function cancelled(): static
    {
        return $this->state(['status' => SaleStatus::Cancelled]);
    }

    /** With its receipt (same organization, branch and time, issued by the sale's user). */
    public function withReceipt(): static
    {
        return $this->afterCreating(fn (Sale $sale) => Receipt::factory()->create(['sale_id' => $sale->id]));
    }
}
