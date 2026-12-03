<?php

use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\MedicineCategory;
use App\Models\Organization;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Purchase;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemBatch;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LocalSetupSeeder;
use Database\Seeders\LocalUserSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;

test('the role seeder creates exactly the three roles and is safe to run twice', function () {
    $this->seed(RoleSeeder::class);
    $this->seed(RoleSeeder::class);

    expect(Role::count())->toBe(3)
        ->and(Role::orderBy('id')->pluck('code')->map->value->all())->toBe(['ADMIN', 'PHARMACIST', 'CASHIER'])
        ->and(Role::orderBy('id')->pluck('name')->all())->toBe(['Administrator', 'Pharmacist', 'Cashier'])
        ->and(Role::where('is_active', false)->count())->toBe(0);
});

test('the role seeder runs in production too', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('db:seed', ['--class' => RoleSeeder::class, '--force' => true])->assertSuccessful();

    expect(Role::count())->toBe(3);
});

test('the database seeder in production seeds only roles', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

    expect(Role::count())->toBe(3)->and(User::count())->toBe(0)->and(Organization::count())->toBe(0)->and(Branch::count())->toBe(0);
});

test('the user seeder refuses to run in production, even when called directly', function () {
    $this->seed(RoleSeeder::class);
    $this->seed(LocalSetupSeeder::class);
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => $this->artisan('db:seed', ['--class' => LocalUserSeeder::class, '--force' => true]))
        ->toThrow(RuntimeException::class, 'only runs in the local and testing');
    expect(User::count())->toBe(0);
});

test('the user seeder needs the organization and main branch first', function () {
    $this->seed(RoleSeeder::class);

    expect(fn () => $this->seed(LocalUserSeeder::class))->toThrow(RuntimeException::class, 'LocalSetupSeeder');
});

test('it creates one .test user per role on the main branch, using the configured passwords', function () {
    config(['seed.passwords' => ['ADMIN' => 'admin-secret-1', 'PHARMACIST' => 'pharm-secret-1', 'CASHIER' => 'cash-secret-1']]);

    $this->seed(DatabaseSeeder::class);

    $main = Branch::where('is_main', true)->sole();
    $users = User::with('role')->orderBy('id')->get();

    expect($users)->toHaveCount(3)
        ->and($users->pluck('email')->all())->toBe(['admin@jocina.test', 'pharmacist@jocina.test', 'cashier@jocina.test'])
        ->and($users->pluck('username')->all())->toBe(['admin', 'pharmacist', 'cashier'])
        ->and($users->pluck('role.code')->map->value->all())->toBe(['ADMIN', 'PHARMACIST', 'CASHIER'])
        ->and($users->pluck('branch_id')->unique()->all())->toBe([$main->id])
        ->and($users->pluck('organization_id')->unique()->all())->toBe([Organization::sole()->id])
        ->and(Hash::check('admin-secret-1', $users[0]->password))->toBeTrue()
        ->and(Hash::check('cash-secret-1', $users[2]->password))->toBeTrue();
});

test('it generates and prints a password when the key is empty', function () {
    config(['seed.passwords' => ['ADMIN' => null, 'PHARMACIST' => '', 'CASHIER' => 'given-pass-1']]);

    $this->seed(RoleSeeder::class);
    $this->seed(LocalSetupSeeder::class);
    $this->artisan('db:seed', ['--class' => LocalUserSeeder::class])
        ->expectsOutputToContain('admin@jocina.test password (shown once)')
        ->expectsOutputToContain('pharmacist@jocina.test password (shown once)')
        ->assertSuccessful();

    expect(User::count())->toBe(3)
        ->and(Hash::check('given-pass-1', User::where('username', 'cashier')->value('password')))->toBeTrue();
});

test('a second run changes no existing user or password', function () {
    config(['seed.passwords' => ['ADMIN' => 'first-pass-1', 'PHARMACIST' => 'first-pass-2', 'CASHIER' => 'first-pass-3']]);
    $this->seed(DatabaseSeeder::class);

    $before = User::orderBy('id')->get(['id', 'password', 'updated_at', 'status', 'branch_id'])->toArray();

    config(['seed.passwords' => ['ADMIN' => 'other-pass-1', 'PHARMACIST' => null, 'CASHIER' => 'other-pass-3']]);
    $this->seed(DatabaseSeeder::class);

    expect(User::orderBy('id')->get(['id', 'password', 'updated_at', 'status', 'branch_id'])->toArray())->toBe($before)
        ->and(User::count())->toBe(3)
        ->and(Role::count())->toBe(3);
});

test('the main branch is found by is_main, not by its code', function () {
    $this->seed(RoleSeeder::class);
    $this->seed(LocalSetupSeeder::class);
    Branch::where('is_main', true)->update(['code' => 'RENAMED', 'name' => 'Renamed Branch']);

    $this->seed(LocalUserSeeder::class);

    expect(User::pluck('branch_id')->unique()->all())->toBe([Branch::sole()->id])->and(Branch::count())->toBe(1);
});

test('the seeded users can sign in', function () {
    config(['seed.passwords' => ['ADMIN' => 'admin-secret-1', 'PHARMACIST' => 'pharm-secret-1', 'CASHIER' => 'cash-secret-1']]);
    $this->seed(DatabaseSeeder::class);

    foreach ([['admin', 'admin-secret-1'], ['pharmacist', 'pharm-secret-1'], ['cashier', 'cash-secret-1']] as [$username, $password]) {
        $this->post('/login', ['identity' => $username.'@jocina.test', 'password' => $password])->assertRedirect('/dashboard');
        auth()->logout();
    }
});

test('nothing else is seeded', function () {
    $this->seed(DatabaseSeeder::class);

    // The categories (L4), medicines (L5), suppliers (L6), customers (L7), purchases (L9), batches and movements (L10), sales and
    // receipts (L12) and prescriptions (L14) tables exist but nothing is seeded into them.
    expect(MedicineCategory::count())->toBe(0)->and(Medicine::count())->toBe(0)->and(Supplier::count())->toBe(0)->and(Customer::count())->toBe(0)->and(Purchase::count())->toBe(0)
        ->and(MedicineBatch::count())->toBe(0)->and(StockMovement::count())->toBe(0)->and(Branch::count())->toBe(1)->and(RoleCode::cases())->toHaveCount(3)
        ->and(Sale::count())->toBe(0)->and(SaleItem::count())->toBe(0)->and(SaleItemBatch::count())->toBe(0)->and(Receipt::count())->toBe(0)
        ->and(Prescription::count())->toBe(0)->and(PrescriptionItem::count())->toBe(0);
});
