<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * The roles are seeded everywhere. The organization, main branch and test
     * users are local and testing only.
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        if (app()->environment(['local', 'testing'])) {
            $this->call(LocalSetupSeeder::class);
            $this->call(LocalUserSeeder::class);
        }
    }
}
