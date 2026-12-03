<?php

use App\Models\Medicine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

// The test environment keeps sessions and the cache in memory (phpunit.xml: SESSION_DRIVER and CACHE_STORE are `array`),
// so a page request writes no session or cache row; nothing is excluded from the statement check below.
test('both alert pages write nothing, for every role', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 10]);
    stockBatch($medicine, $branch, 3, '2026-06-20');
    stockBatch($medicine, $branch, 5, '2026-06-01');
    $inactive = Medicine::factory()->create(['organization_id' => $organization->id, 'status' => 'Inactive']);
    stockBatch($inactive, $branch, 4, '2026-06-10');

    $tables = ['medicines', 'medicine_batches', 'stock_movements', 'sales', 'receipts', 'prescriptions'];
    $snapshot = fn (): array => collect($tables)->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()])->all();
    $before = $snapshot();

    $statements = statementsOf(function () {
        foreach ([[], ['status' => 'Low Stock'], ['search' => 'x', 'page' => 1]] as $query) {
            $this->get(route('alerts.low-stock', $query))->assertOk();
        }
        foreach ([[], ['status' => 'Expired'], ['search' => 'x', 'page' => 1]] as $query) {
            $this->get(route('alerts.expiry', $query))->assertOk();
        }
    });

    expect($snapshot())->toBe($before)
        ->and(collect($statements)->filter(fn (string $sql): bool => preg_match('/^\s*(insert|update|delete|replace)\b/i', $sql) === 1)->all())->toBe([]);
})->with(['admin', 'pharmacist', 'cashier']);

test('the alert controller and views never write a record', function (string $path) {
    $source = file_get_contents(base_path($path));

    expect($source)->not->toMatch('/->(save|update|delete|forceDelete|create|insert|increment|decrement|forceFill|markVoided)\s*\(/')
        ->not->toMatch('/::(create|insert|update|query\(\)->update)\s*\(/')
        ->not->toMatch('/lockForUpdate|sharedLock/');
})->with(['app/Http/Controllers/AlertController.php', 'resources/views/alerts/low-stock.blade.php', 'resources/views/alerts/expiry.blade.php', 'resources/views/alerts/_card.blade.php']);
