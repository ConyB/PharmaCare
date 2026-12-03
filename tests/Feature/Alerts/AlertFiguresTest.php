<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala, 30 warning days: last day 15 July
});

/** The number on an alert card (`<span>Label</span><strong>N</strong>`). */
function alertCard(string $html, string $label): int
{
    expect(preg_match('#<div><span>'.preg_quote($label, '#').'</span><strong>(\d+)</strong>#', $html, $match))->toBe(1);

    return (int) $match[1];
}

/** The number on a shared stat card (Current Stock, Medicines). */
function statCard(string $html, string $label): int
{
    expect(preg_match('#<span class="stat-label">'.preg_quote($label, '#').'</span><strong class="stat-value">(\d+)</strong>#', $html, $match))->toBe(1);

    return (int) $match[1];
}

/** The filtered total of an alert list ("Showing a–b of N alerts"). */
function alertTotal(string $html): int
{
    expect(preg_match('#Showing \d+–\d+ of (\d+) alerts#', $html, $match))->toBe(1);

    return (int) $match[1];
}

/** A busy branch: low and out-of-stock medicines (active and inactive), expired, expiring, safe and depleted batches, another branch. */
function mixedAlertStock(int $organizationId, Branch $branch, Branch $other, MedicineCategory $category): void
{
    $make = fn (string $name, int $reorder, array $extra = []) => Medicine::factory()->create(['organization_id' => $organizationId, 'name' => $name, 'reorder_level' => $reorder, ...$extra]);

    $low = $make('Mix Low', 20, ['medicine_category_id' => $category->id]);
    stockBatch($low, $branch, 7, '2026-06-15');                 // expiring today
    stockBatch($low, $branch, 5, '2026-06-10');                 // expired
    stockBatch($low, $branch, 0, '2026-06-05');                 // expired, depleted
    $out = $make('Mix Out', 5);
    stockBatch($out, $branch, 9, '2026-05-01');                 // expired only: Out of Stock
    $in = $make('Mix In', 5);
    stockBatch($in, $branch, 30, '2026-07-15');                 // last warning day
    stockBatch($in, $branch, 30, '2026-07-16');                 // safe
    $inactive = $make('Mix Inactive', 50, ['status' => 'Inactive']);
    stockBatch($inactive, $branch, 4, '2026-06-01');            // expired, inactive medicine: an expiry alert, never a low-stock one
    stockBatch($inactive, $branch, 6, '2026-06-30');
    $make('Mix Empty', 1);                                      // no batch: Out of Stock
    stockBatch($low, $other, 999, '2026-06-01');                // another branch
}

test('every alert card equals the matching list total, with and without filters, and the Current Stock and Medicines cards', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $category = MedicineCategory::factory()->create(['organization_id' => $organization->id]);
    mixedAlertStock($organization->id, $branch, Branch::factory()->create(['organization_id' => $organization->id]), $category);

    $low = $this->get(route('alerts.low-stock'))->getContent();
    $expiry = $this->get(route('alerts.expiry'))->getContent();
    $stock = $this->get(route('stock.index'))->getContent();
    $medicines = $this->get(route('medicines.index'))->getContent();

    // Low Stock: the cards are the list's totals per status.
    expect(alertCard($low, 'Low Stock Medicines'))->toBe(alertTotal($this->get(route('alerts.low-stock', ['status' => 'Low Stock']))->getContent()))->toBe(1)
        ->and(alertCard($low, 'Out of Stock Medicines'))->toBe(alertTotal($this->get(route('alerts.low-stock', ['status' => 'Out of Stock']))->getContent()))->toBe(2)
        ->and(alertTotal($low))->toBe(3);

    // Expiry: the cards are the list's totals per status, and Units at Risk the sum of Quantity Remaining over every row.
    $allRows = collect(range(1, 2))->map(fn (int $page) => $this->get(route('alerts.expiry', ['page' => $page]))->getContent())->implode('');
    preg_match_all('#<td class="numeric"><strong>(\d+)</strong></td>#', $allRows, $quantities);

    expect(alertCard($expiry, 'Expired Batches'))->toBe(alertTotal($this->get(route('alerts.expiry', ['status' => 'Expired']))->getContent()))->toBe(3)
        ->and(alertCard($expiry, 'Expiring Soon'))->toBe(alertTotal($this->get(route('alerts.expiry', ['status' => 'Expiring Soon']))->getContent()))->toBe(3)
        ->and(alertTotal($expiry))->toBe(6)
        ->and(alertCard($expiry, 'Units at Risk'))->toBe(array_sum(array_map('intval', $quantities[1])))->toBe(5 + 9 + 4 + 7 + 30 + 6);

    // The same figures as Current Stock and Medicines (one rule, CurrentStock::summary()).
    expect(alertCard($low, 'Low Stock Medicines'))->toBe(statCard($stock, 'Low Stock Medicines'))->toBe(statCard($medicines, 'Low Stock Medicines'))
        ->and(alertCard($low, 'Out of Stock Medicines'))->toBe(statCard($stock, 'Out of Stock Medicines'))->toBe(statCard($medicines, 'Out of Stock'))
        ->and(alertCard($expiry, 'Expiring Soon'))->toBe(statCard($stock, 'Expiring Batches'))->toBe(statCard($medicines, 'Expiring Batches'));

    // Filters reduce the rows, never the cards.
    $filteredLow = $this->get(route('alerts.low-stock', ['search' => 'Mix Low', 'category' => $category->id]))->getContent();
    $filteredExpiry = $this->get(route('alerts.expiry', ['search' => 'Mix', 'category' => $category->id]))->getContent();

    expect(alertTotal($filteredLow))->toBe(1)->and(alertCard($filteredLow, 'Out of Stock Medicines'))->toBe(2)
        ->and(alertTotal($filteredExpiry))->toBe(2)->and(alertCard($filteredExpiry, 'Units at Risk'))->toBe(61)
        ->and(alertCard($filteredExpiry, 'Expired Batches'))->toBe(3);
})->with(['admin', 'pharmacist', 'cashier']);

test('one "today" per request: a page built across midnight never mixes two dates', function () {
    [, $organization, $branch] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Midnight Med', 'reorder_level' => 10]);
    stockBatch($medicine, $branch, 4, '2026-06-14', ['batch_number' => 'MID-14']);   // its last day is the 14th
    $this->travelTo(Carbon::parse('2026-06-14 23:59:59'));

    // DB::listen runs this callback after every SQL statement. CurrentStock::forRequest() reads "today" first and then
    // the warning days from system_settings; the moment that settings query has run, the callback moves the clock past
    // midnight (once). So "today" (the 14th) is already fixed, and EVERYTHING after it (summary(), the rows, the badges,
    // the days labels, the Batch modals) runs on the 15th. If any of it read the clock again instead of using the one
    // CurrentStock, it would see the batch as Expired and the page would contradict itself.
    $moved = false;
    DB::listen(function ($query) use (&$moved) {
        if (! $moved && str_contains($query->sql, 'expiry_warning_days')) {
            $moved = true;
            $this->travelTo(Carbon::parse('2026-06-15 00:00:01'));
        }
    });

    $expiry = $this->get(route('alerts.expiry'))->getContent();

    // The clock really moved during the request, yet the whole page still says the 14th: Expiring Soon, "Expires today",
    // counted once on the Expiring Soon card and in its modal, never Expired.
    expect($moved)->toBeTrue()->and(now()->toDateString())->toBe('2026-06-15')
        ->and($expiry)->toMatch('/MID-14.*?<span class="alerts-days ">Expires today<\/span>.*?<td>Expires today<\/td>.*?<span class="badge-status warning">Expiring Soon<\/span>/s')
        ->toContain('<dt>Expiry Status</dt><dd><span class="badge-status warning">Expiring Soon</span></dd>')
        ->toContain('<dt>Saleability</dt><dd><span class="badge-status success">Saleable</span></dd>')
        ->not->toContain('Expired 1 day ago')
        ->and(alertCard($expiry, 'Expiring Soon'))->toBe(1)
        ->and(alertCard($expiry, 'Expired Batches'))->toBe(0)
        ->and(alertCard($expiry, 'Units at Risk'))->toBe(4);

    // The same for Low Stock: on the 14th the 4 units are still saleable (Low Stock, not Out of Stock), card and row alike.
    $moved = false;
    $this->travelTo(Carbon::parse('2026-06-14 23:59:59'));
    $low = $this->get(route('alerts.low-stock'))->getContent();

    expect($moved)->toBeTrue()
        ->and($low)->toMatch('/Midnight Med.*?<strong>4<\/strong>.*?<span class="badge-status warning">Low Stock<\/span>.*?<td>14 Jun 2026<\/td>/s')
        ->and(alertCard($low, 'Low Stock Medicines'))->toBe(1)
        ->and(alertCard($low, 'Out of Stock Medicines'))->toBe(0);
});

test('the alert controller reads "today" only through one CurrentStock per page, never from the clock', function () {
    $source = file_get_contents(app_path('Http/Controllers/AlertController.php'));

    expect(substr_count($source, 'CurrentStock::forRequest('))->toBe(2)
        ->and($source)->not->toMatch('/\b(today|now)\s*\(/')->not->toContain('Carbon');
});
