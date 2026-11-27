<?php

namespace Database\Seeders;

use App\Enums\RecordStatus;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\SystemSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Creates the local/testing starting data: JOCINA Pharmacy, its settings row and
 * the Main Branch. Safe to run twice: it only creates what is missing and never
 * overwrites values that were changed later.
 */
class LocalSetupSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('LocalSetupSeeder only runs in the local and testing environments.');
        }

        DB::transaction(function (): void {
            $organization = Organization::where('slug', 'jocina-pharmacy')->first()
                ?? Organization::forceCreate([
                    'name' => 'JOCINA Pharmacy',
                    'slug' => 'jocina-pharmacy',
                    'status' => RecordStatus::Active,
                ]);

            // Found by is_main, not by code: the code or name may have been edited since.
            if (! Branch::forOrganization($organization)->where('is_main', true)->exists()) {
                Branch::forceCreate([
                    'organization_id' => $organization->id,
                    'name' => 'Main Branch',
                    'code' => 'MAIN',
                    'status' => RecordStatus::Active,
                    'is_main' => true,
                ]);
            }

            if (! SystemSetting::forOrganization($organization)->exists()) {
                SystemSetting::forceCreate([
                    'organization_id' => $organization->id,
                    'pharmacy_name' => 'JOCINA Pharmacy',
                    'currency_code' => 'UGX',
                    'expiry_warning_days' => 30,
                ]);
            }
        });
    }
}
