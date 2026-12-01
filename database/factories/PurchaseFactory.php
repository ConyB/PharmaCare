<?php

namespace Database\Factories;

use App\Enums\PurchaseStatus;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test purchases only (never real or prototype data). The branch, supplier and creator belong to the same
 * organization. The reference here is a test value; real references come from ReferenceNumberService.
 * A purchase made here has no items and a zero total until withItems() is used.
 *
 * @extends Factory<Purchase>
 */
class PurchaseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'branch_id' => fn (array $attributes) => Branch::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'supplier_id' => fn (array $attributes) => Supplier::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'created_by' => fn (array $attributes) => User::factory()->admin()->create(['organization_id' => $attributes['organization_id'], 'branch_id' => null])->id,
            'received_by' => null,
            'purchase_reference' => 'PUR-'.now()->format('Y').'-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT),
            'supplier_invoice_number' => null,
            'purchase_date' => now()->toDateString(),
            'status' => PurchaseStatus::Draft,
            'subtotal' => '0.00',
            'total_amount' => '0.00',
            'notes' => null,
            'received_at' => null,
        ];
    }

    public function cancelled(): static
    {
        return $this->state(['status' => PurchaseStatus::Cancelled]);
    }

    /** A Received status only, for list and filter tests: no batches or movements (a real receive is PurchaseService::receive). */
    public function received(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PurchaseStatus::Received,
            'received_by' => $attributes['created_by'],
            'received_at' => now(),
        ]);
    }

    /**
     * Gives the purchase items and matching totals. Each line is [quantity, unit cost text]; the medicines are new
     * Active medicines of the same organization.
     *
     * @param  list<array{0: int, 1: string}>  $lines
     */
    public function withItems(array $lines = [[2, '1000.00']]): static
    {
        return $this->afterCreating(function (Purchase $purchase) use ($lines): void {
            $total = 0;

            foreach ($lines as [$quantity, $unitCost]) {
                $lineCents = $quantity * Money::toCents($unitCost);
                $total += $lineCents;

                $item = PurchaseItem::line(
                    Medicine::factory()->create(['organization_id' => $purchase->organization_id])->id,
                    $quantity,
                    $unitCost,
                    Money::fromCents($lineCents),
                );
                $item->purchase_id = $purchase->id;
                $item->save();
            }

            $purchase->forceFill(['subtotal' => Money::fromCents($total), 'total_amount' => Money::fromCents($total)])->save();
        });
    }
}
