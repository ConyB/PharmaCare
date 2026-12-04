<?php

use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

// The test environment keeps sessions and the cache in memory (phpunit.xml: SESSION_DRIVER and CACHE_STORE are `array`),
// so a page request writes no session or cache row; nothing is excluded from the statement check below.
test('loading the dashboard writes nothing', function (string $role) {
    [$user, $organization, $main] = signedInAs($role);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 10]);
    stockBatch($medicine, $main, 3, '2026-06-20');
    stockBatch($medicine, $main, 5, '2026-06-01');
    $sale = Sale::factory()->withReceipt()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'user_id' => $user->id, 'sale_date' => '2026-06-15 09:00:00']);
    SaleItem::factory()->create(['sale_id' => $sale->id, 'medicine_id' => $medicine->id]);
    Sale::factory()->cancelled()->withReceipt()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'user_id' => $user->id, 'sale_date' => '2026-06-15 08:00:00']);
    Purchase::factory()->received()->withItems()->create(['organization_id' => $organization->id, 'branch_id' => $main->id]);
    Prescription::factory()->withItems()->create(['organization_id' => $organization->id, 'branch_id' => $main->id]);

    $tables = ['medicines', 'medicine_batches', 'stock_movements', 'sales', 'receipts', 'purchases', 'prescriptions'];
    $snapshot = fn (): array => collect($tables)->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()])->all();
    $before = $snapshot();

    $statements = statementsOf(fn () => $this->get(route('dashboard'))->assertOk());

    expect($snapshot())->toBe($before)
        ->and(collect($statements)->filter(fn (string $sql): bool => preg_match('/^\s*(insert|update|delete|replace)\b/i', $sql) === 1)->all())->toBe([]);
})->with(['admin', 'pharmacist', 'cashier']);

test('the dashboard controller, data class, views and components never write or lock a record', function () {
    $paths = ['app/Http/Controllers/DashboardController.php', 'app/Support/DashboardData.php'];
    foreach ([resource_path('views/dashboard'), resource_path('views/components/dashboard')] as $folder) {
        foreach (File::allFiles($folder) as $file) {
            $paths[] = $file->getPathname();
        }
    }

    foreach ($paths as $path) {
        $source = file_get_contents(str_starts_with($path, 'app/') ? base_path($path) : $path);

        expect($source)->not->toMatch('/->(save|update|delete|forceDelete|create|insert|increment|decrement|forceFill|markVoided|markCancelled)\s*\(/')
            ->not->toMatch('/::(create|insert|update|query\(\)->update)\s*\(/')
            ->not->toMatch('/lockForUpdate|sharedLock|DB::(statement|unprepared)/');
    }
});
