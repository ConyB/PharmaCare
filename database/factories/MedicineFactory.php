<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test medicines only (never real or prototype data). The category belongs to the same organization.
 *
 * @extends Factory<Medicine>
 */
class MedicineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'medicine_category_id' => fn (array $attributes) => MedicineCategory::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'name' => 'Sample Medicine '.fake()->unique()->numberBetween(1, 999999),
            'generic_name' => null,
            'dosage_form' => 'Tablet',
            'strength' => '500 mg',
            'unit' => 'Tablet',
            'selling_price' => '1000.00',
            'reorder_level' => 10,
            'description' => null,
            'status' => RecordStatus::Active,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['status' => RecordStatus::Inactive]);
    }
}
