<?php

/*
|--------------------------------------------------------------------------
| Local test-user passwords
|--------------------------------------------------------------------------
|
| Read by LocalUserSeeder (local and testing only). An empty value means the
| seeder generates a password and prints it once.
|
*/

return [
    'passwords' => [
        'ADMIN' => env('SEED_ADMIN_PASSWORD'),
        'PHARMACIST' => env('SEED_PHARMACIST_PASSWORD'),
        'CASHIER' => env('SEED_CASHIER_PASSWORD'),
    ],
];
