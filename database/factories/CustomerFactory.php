<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\Customer;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test customers only (never real or prototype data).
 *
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => 'Sample Customer '.fake()->unique()->numberBetween(1, 999999),
            'phone' => null,
            'email' => null,
            'address' => null,
            'notes' => null,
            'status' => RecordStatus::Active,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['status' => RecordStatus::Inactive]);
    }
}
