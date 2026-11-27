<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Sample Pharmacy '.fake()->unique()->numberBetween(1, 99999);

        return [
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'status' => RecordStatus::Active,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['status' => RecordStatus::Inactive]);
    }
}
