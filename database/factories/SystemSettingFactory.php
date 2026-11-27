<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\SystemSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SystemSetting>
 */
class SystemSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'pharmacy_name' => 'Sample Pharmacy '.fake()->unique()->numberBetween(1, 99999),
            'currency_code' => 'UGX',
            'expiry_warning_days' => 30,
        ];
    }
}
