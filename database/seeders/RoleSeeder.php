<?php

namespace Database\Seeders;

use App\Enums\RoleCode;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * The three approved roles. Runs in every environment and is safe to run twice.
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (RoleCode::cases() as $code) {
            Role::updateOrCreate(
                ['code' => $code->value],
                ['name' => $code->label(), 'description' => $code->description()],
            );
        }
    }
}
