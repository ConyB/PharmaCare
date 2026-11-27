<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\Branch;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1, 99999);

        return [
            'organization_id' => Organization::factory(),
            'name' => 'Sample Branch '.$number,
            'code' => 'BR'.$number,
            'phone' => null,
            'email' => null,
            'address' => null,
            'status' => RecordStatus::Active,
            'is_main' => false,
        ];
    }

    public function main(): static
    {
        return $this->state(['is_main' => true]);
    }

    public function inactive(): static
    {
        return $this->state(['status' => RecordStatus::Inactive]);
    }
}
