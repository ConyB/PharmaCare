<?php

use App\Models\Medicine;
use App\Models\Sale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

test('"today" is the Kampala calendar day: 23:59:59 yesterday does not count, 00:00:00 today does, as in Sales History', function (string $role, string $card) {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
    [$user, $organization, $main] = signedInAs($role);
    $sale = fn (string $at, string $total): Sale => Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'user_id' => $user->id, 'sale_date' => $at, 'total_amount' => $total]);
    $sale('2026-06-14 23:59:59', '4000.00');
    $sale('2026-06-15 00:00:00', '1500.00');

    $dashboard = $this->get(route('dashboard'))->getContent();
    $history = $this->get(route('sales.index', ['date' => 'today', 'status' => 'Completed']))->getContent();

    expect(statCardValue($dashboard, $card))->toBe('UGX 1,500')
        ->and(listedMoneyCents($history))->toBe(150000)
        ->and(listFooterTotal($history))->toBe(1);
})->with([
    'admin' => ['admin', "Today's Sales"],
    'pharmacist' => ['pharmacist', "Today's Pharmacy Sales"],
    'cashier' => ['cashier', "Today's Sales"],
]);

test('one "today" per request: a dashboard built across midnight never mixes two days', function (string $role, string $card) {
    [$user, $organization, $main] = signedInAs($role);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 10]);
    stockBatch($medicine, $main, 4, '2026-06-14', ['batch_number' => 'MID-14']);   // its last saleable day is the 14th
    Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'user_id' => $user->id, 'sale_date' => '2026-06-14 23:30:00', 'total_amount' => '10000.00']);
    $this->get(route('dashboard'));   // loads the user's role and organization before the clock trick
    $this->travelTo(Carbon::parse('2026-06-14 23:59:59'));

    // DB::listen runs after every SQL statement. CurrentStock::forRequest() reads "today" first and then the warning days
    // from system_settings; right after that query the clock moves past midnight (once). Everything after it (the stock
    // summary, the sales windows, the header date) must still use the 14th, or the page would contradict itself.
    $moved = false;
    DB::listen(function ($query) use (&$moved) {
        if (! $moved && str_contains($query->sql, 'expiry_warning_days')) {
            $moved = true;
            $this->travelTo(Carbon::parse('2026-06-15 00:00:01'));
        }
    });

    $dashboard = $this->get(route('dashboard'))->getContent();

    expect($moved)->toBeTrue()->and(now()->toDateString())->toBe('2026-06-15')
        ->and(statCardValue($dashboard, $card))->toBe('UGX 10,000')
        ->and($dashboard)->toContain('Sunday, 14 June 2026')->not->toContain('Monday, 15 June 2026');
    // The batch is still saleable on the 14th: Expiring for the staff, Low Stock (not Out of Stock) for the Cashier.
    if ($role === 'cashier') {
        expect($dashboard)->toContain('<strong>1 Low Stock Medicines</strong>')->toContain('<strong>0 Out of Stock</strong>');
    } else {
        expect(statCardValue($dashboard, 'Expiring Batches'))->toBe('1');
    }
})->with([
    'admin' => ['admin', "Today's Sales"],
    'pharmacist' => ['pharmacist', "Today's Pharmacy Sales"],
    'cashier' => ['cashier', "Today's Sales"],
]);

test('the dashboard reads "today" only through its one CurrentStock, never from the clock', function (string $path) {
    $source = file_get_contents(base_path($path));

    expect($source)->not->toMatch('/\b(today|now)\s*\(/')->not->toContain('Carbon');
})->with(['app/Support/DashboardData.php', 'app/Http/Controllers/DashboardController.php', 'resources/views/dashboard/admin.blade.php', 'resources/views/dashboard/pharmacist.blade.php', 'resources/views/dashboard/cashier.blade.php']);
