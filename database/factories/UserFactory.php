<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * Creates a Cashier in a fresh organization and branch unless told otherwise.
 * The default password is "password".
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'branch_id' => fn (array $attributes) => Branch::factory()->main()->create(['organization_id' => $attributes['organization_id']])->id,
            'role_id' => fn () => RoleFactory::findOrCreate(RoleCode::Cashier)->id,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => null,
            'username' => fake()->unique()->userName(),
            'password' => static::$password ??= Hash::make('password'),
            'status' => RecordStatus::Active,
        ];
    }

    public function admin(): static
    {
        return $this->state(['role_id' => RoleFactory::findOrCreate(RoleCode::Admin)->id]);
    }

    public function pharmacist(): static
    {
        return $this->state(['role_id' => RoleFactory::findOrCreate(RoleCode::Pharmacist)->id]);
    }

    public function cashier(): static
    {
        return $this->state(['role_id' => RoleFactory::findOrCreate(RoleCode::Cashier)->id]);
    }

    public function inactive(): static
    {
        return $this->state(['status' => RecordStatus::Inactive]);
    }

    public function withoutBranch(): static
    {
        return $this->state(['branch_id' => null]);
    }
}
