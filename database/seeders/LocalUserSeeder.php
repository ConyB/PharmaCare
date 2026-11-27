<?php

namespace Database\Seeders;

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * One fake `.test` user per role, for local and testing only, in the JOCINA
 * organization on its main branch. Passwords come from config/seed.php; an empty
 * one is generated and printed once. Existing users are never touched, so a
 * second run changes nothing.
 */
class LocalUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('LocalUserSeeder only runs in the local and testing environments.');
        }

        $organization = Organization::where('slug', 'jocina-pharmacy')->first();
        $branch = $organization
            ? Branch::forOrganization($organization)->where('is_main', true)->first()
            : null;

        if (! $organization || ! $branch) {
            throw new RuntimeException('Run LocalSetupSeeder first: the organization and its main branch are missing.');
        }

        $users = [
            [RoleCode::Admin, 'Test Administrator', 'admin'],
            [RoleCode::Pharmacist, 'Test Pharmacist', 'pharmacist'],
            [RoleCode::Cashier, 'Test Cashier', 'cashier'],
        ];

        foreach ($users as [$code, $name, $username]) {
            $email = $username.'@jocina.test';

            if (User::where('email', $email)->orWhere('username', $username)->exists()) {
                continue;
            }

            $password = config('seed.passwords.'.$code->value);
            $generated = blank($password);

            if ($generated) {
                $password = Str::password(16, symbols: false);
            }

            $user = new User(['name' => $name, 'email' => $email, 'username' => $username]);
            $user->password = Hash::make($password);
            $user->forceFill([
                'organization_id' => $organization->id,
                'branch_id' => $branch->id,
                'role_id' => Role::where('code', $code->value)->firstOrFail()->id,
                'status' => RecordStatus::Active,
            ])->save();

            if ($generated) {
                $this->command?->warn("{$email} password (shown once): {$password}");
            }
        }
    }
}
