<?php

namespace Database\Factories;

use App\Enums\RoleCode;
use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return $this->valuesFor(RoleCode::Cashier);
    }

    public function admin(): static
    {
        return $this->state($this->valuesFor(RoleCode::Admin));
    }

    public function pharmacist(): static
    {
        return $this->state($this->valuesFor(RoleCode::Pharmacist));
    }

    public function cashier(): static
    {
        return $this->state($this->valuesFor(RoleCode::Cashier));
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    /**
     * The role row for a code, created once. Roles are unique, so tests share it.
     */
    public static function findOrCreate(RoleCode $code): Role
    {
        return Role::query()->where('code', $code->value)->first()
            ?? Role::factory()->state((new self)->valuesFor($code))->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function valuesFor(RoleCode $code): array
    {
        return [
            'name' => $code->label(),
            'code' => $code,
            'description' => $code->description(),
            'is_active' => true,
        ];
    }
}
