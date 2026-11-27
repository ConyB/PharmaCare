<?php

use App\Enums\RecordStatus;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\SystemSetting;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LocalSetupSeeder;
use Illuminate\Support\Facades\DB;

test('it creates exactly one organization, one branch and one settings row', function () {
    $this->seed(LocalSetupSeeder::class);

    $organization = Organization::sole();
    $branch = Branch::sole();
    $settings = SystemSetting::sole();

    expect($organization->name)->toBe('JOCINA Pharmacy')
        ->and($organization->slug)->toBe('jocina-pharmacy')
        ->and($organization->status)->toBe(RecordStatus::Active)
        ->and($branch->organization_id)->toBe($organization->id)
        ->and($branch->name)->toBe('Main Branch')
        ->and($branch->code)->toBe('MAIN')
        ->and($branch->status)->toBe(RecordStatus::Active)
        ->and($branch->is_main)->toBeTrue()
        ->and([$branch->phone, $branch->email, $branch->address])->each->toBeNull()
        ->and($settings->organization_id)->toBe($organization->id)
        ->and($settings->pharmacy_name)->toBe('JOCINA Pharmacy')
        ->and($settings->currency_code)->toBe('UGX')
        ->and($settings->expiry_warning_days)->toBe(30)
        ->and([
            $settings->logo_path, $settings->phone, $settings->email, $settings->address,
            $settings->receipt_header, $settings->receipt_footer, $settings->default_low_stock_threshold,
        ])->each->toBeNull();
});

test('it seeds nothing else', function () {
    $this->seed(LocalSetupSeeder::class);

    $tables = collect(DB::select('show tables'))->map(fn ($row) => array_values((array) $row)[0])
        ->reject(fn ($table) => in_array($table, ['organizations', 'branches', 'system_settings', 'migrations']));

    foreach ($tables as $table) {
        expect(DB::table($table)->count())->toBe(0, $table);
    }
});

test('a second run creates no duplicates and keeps changed values', function () {
    $this->seed(LocalSetupSeeder::class);

    Organization::sole()->update(['name' => 'Renamed Pharmacy']);
    SystemSetting::sole()->update(['expiry_warning_days' => 60]);

    $this->seed(LocalSetupSeeder::class);

    expect(Organization::count())->toBe(1)
        ->and(Branch::count())->toBe(1)
        ->and(SystemSetting::count())->toBe(1)
        ->and(Organization::sole()->name)->toBe('Renamed Pharmacy')
        ->and(SystemSetting::sole()->expiry_warning_days)->toBe(60);
});

test('it finds the main branch by is_main, so a changed code creates no second branch', function () {
    $this->seed(LocalSetupSeeder::class);
    Branch::sole()->update(['code' => 'HQ', 'name' => 'Headquarters']);

    $this->seed(LocalSetupSeeder::class);

    expect(Branch::count())->toBe(1)
        ->and(Branch::sole()->code)->toBe('HQ')
        ->and(Branch::sole()->name)->toBe('Headquarters');
});

test('DatabaseSeeder runs the setup seeder in the testing environment', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Organization::count())->toBe(1)->and(Branch::count())->toBe(1);
});

test('the setup seeder refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('db:seed', ['--class' => LocalSetupSeeder::class, '--force' => true]);
})->throws(RuntimeException::class, 'only runs in the local and testing');

test('DatabaseSeeder seeds nothing in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

    expect(Organization::count())->toBe(0)->and(Branch::count())->toBe(0);
});
