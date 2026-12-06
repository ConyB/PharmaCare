<?php

use App\Models\Branch;
use App\Models\Sale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * The Sales Report (L17B, plan D26): the scope's sales in the period, Sales History's search and filters, the frozen
 * columns, cards from Completed sales only (scope and period, never the filters).
 */

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** A Sales Report row without its reference (a random factory number): date / time, customer, seller, payment, total, status, action. */
function saleRowWithoutReference(array $row): array
{
    return array_slice($row, 1);
}

test('the frozen columns, newest first, 8 per page; a Cancelled sale keeps its original total', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    $first = $this->get(route('reports.sales'))->assertOk()->getContent();
    $second = $this->get(route('reports.sales', ['page' => 2]))->assertOk()->getContent();

    expect($first)->toContain('<div><h1>Sales Report</h1><p>Review completed sales using historical transaction totals.</p></div>')
        ->toContain('<tr><th>Sale Reference</th><th>Date / Time</th><th>Customer</th><th>Processed By</th><th>Payment</th><th class="report-numeric">Total</th><th>Status</th><th class="table-actions">Action</th></tr>')
        ->toContain('<div><h2>Sales transactions</h2><p>Filtered sales retain their original recorded totals.</p></div>')
        ->toContain('<span>11 results</span>')
        ->toContain('Showing 1–8 of 11 records')
        ->and(array_map('saleRowWithoutReference', tableRows($first)))->toBe([
            ['15 Jun 2026 9:00 AM', 'Walk-in Customer', 'Rec Seller', 'Cash', 'UGX 1,000', 'Completed', 'View'],
            ['15 Jun 2026 12:00 AM', 'Rec Customer', 'Rec Seller', 'Mobile Money', 'UGX 2,500.50', 'Completed', 'View'],
            ['14 Jun 2026 11:59 PM', 'Walk-in Customer', 'Rec Cashier', 'Cash', 'UGX 1,000', 'Completed', 'View'],
            ['13 Jun 2026 3:30 PM', 'Rec Customer', 'Rec Seller', 'Cash', 'UGX 700', 'Completed', 'View'],
            ['12 Jun 2026 8:00 AM', 'Walk-in Customer', 'Rec Cashier', 'Cash', 'UGX 1,200', 'Cancelled', 'View'],
            ['10 Jun 2026 12:00 PM', 'Walk-in Customer', 'Rec Seller', 'Cash', 'UGX 1,000', 'Completed', 'View'],
            ['09 Jun 2026 12:00 AM', 'Walk-in Customer', 'Rec Seller', 'Mobile Money', 'UGX 4,000', 'Cancelled', 'View'],
            ['08 Jun 2026 11:59 PM', 'Rec Customer', 'Rec Seller', 'Cash', 'UGX 1,500', 'Completed', 'View'],
        ])
        ->and(array_map('saleRowWithoutReference', tableRows($second)))->toBe([
            ['01 Jun 2026 12:00 AM', 'Walk-in Customer', 'Rec Seller', 'Mobile Money', 'UGX 2,000', 'Completed', 'View'],
            ['31 May 2026 11:59 PM', 'Walk-in Customer', 'Rec Seller', 'Cash', 'UGX 3,000', 'Completed', 'View'],
            ['17 May 2026 12:00 AM', 'Walk-in Customer', 'Rec Cashier', 'Cash', 'UGX 1,001', 'Completed', 'View'],
        ]);
    expect($first)->toContain('<span class="badge-status danger">Cancelled</span>')->toContain('<span class="badge-status success">Completed</span>');
});

test('the cards: Completed sales of the period only, a dispensing sale counted, the average rounded half up to shillings', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    $html = $this->get(route('reports.sales'))->getContent();

    // Completed in Last 30 Days: 1,000 + 2,500.50 + 1,000 + 700 (dispensing) + 1,000 + 1,500 + 2,000 + 3,000 + 1,001.
    expect(statCardValue($html, 'Sales Revenue'))->toBe('UGX 13,701.50')
        ->and(statCardValue($html, 'Completed Transactions'))->toBe('9')
        // 13,701.50 / 9 = 1,522.39 shillings: 1,522.
        ->and(statCardValue($html, 'Average Sale Value'))->toBe('UGX 1,522')
        ->and(statCardValue($html, 'Mobile Money'))->toBe('UGX 4,500.50')
        ->and($html)->toContain('<span class="stat-note">Completed sales only</span>')
        ->toContain('<span class="stat-note">Cancelled sales excluded from revenue</span>')
        ->toContain('<span class="stat-note">Historical sale totals</span>')
        ->toContain('<span class="stat-note">Completed mobile-money sales</span>');
});

test('a dispensing sale is a sale like any other: listed and counted (ROADMAP L14)', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);
    $dispensing = Sale::query()->whereNotNull('prescription_id')->sole();

    $rows = rowsOfEveryPage('reports.sales', ['period' => 'custom', 'from' => '2026-06-13', 'to' => '2026-06-13']);
    $html = $this->get(route('reports.sales', ['period' => 'custom', 'from' => '2026-06-13', 'to' => '2026-06-13']))->getContent();

    expect($rows)->toBe([[$dispensing->sale_reference, '13 Jun 2026 3:30 PM', 'Rec Customer', 'Rec Seller', 'Cash', 'UGX 700', 'Completed', 'View']])
        ->and(statCardValue($html, 'Sales Revenue'))->toBe('UGX 700')
        ->and(statCardValue($html, 'Completed Transactions'))->toBe('1');
});

test('the average rounds half up to whole shillings', function (array $totals, string $average) {
    [$admin, , $main] = signedInAs('admin');
    foreach ($totals as $total) {
        Sale::factory()->create(['organization_id' => $admin->organization_id, 'branch_id' => $main->id, 'user_id' => $admin->id, 'sale_date' => '2026-06-15 09:00:00', 'subtotal' => $total, 'total_amount' => $total, 'amount_paid' => $total]);
    }

    expect(statCardValue($this->get(route('reports.sales'))->getContent(), 'Average Sale Value'))->toBe($average);
})->with([
    '1,000.33 down' => [['1000.00', '1000.00', '1001.00'], 'UGX 1,000'],
    '1,000.50 up' => [['1000.00', '1001.00'], 'UGX 1,001'],
    'no sale' => [[], 'UGX 0'],
]);

test('the cards ignore the search, payment and status filters; the rows follow them', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);
    $cards = fn (string $html): array => array_map(fn (string $label): string => statCardValue($html, $label), ['Sales Revenue', 'Completed Transactions', 'Average Sale Value', 'Mobile Money']);
    $plain = $cards($this->get(route('reports.sales'))->getContent());

    foreach ([['search' => 'Rec Customer'], ['payment' => 'Mobile Money'], ['status' => 'Cancelled']] as $query) {
        $html = $this->get(route('reports.sales', $query))->getContent();
        expect($cards($html))->toBe($plain)->and(listFooterTotal($html))->toBeLessThan(11);
    }
});

test('the filters: Sales History\'s search, Payment Method and Sale Status; unknown values are no filter', function (array $query, int $rows) {
    [, $organization, $main] = signedInAs('pharmacist');
    periodReportFixture($organization, $main);

    $html = $this->get(route('reports.sales', $query))->assertOk()->getContent();

    expect(count(rowsOfEveryPage('reports.sales', $query)))->toBe($rows);
    if ($rows === 0) {
        expect($html)->toContain('No sales found for the selected period and scope.')->toContain('Try another scope, period, search, or filter.');
    }
})->with([
    'a customer' => [['search' => 'rec customer'], 3],
    'Walk-in Customer: the sales without a customer' => [['search' => 'Walk-in'], 8],
    'the seller (Processed By)' => [['search' => 'Rec Cashier'], 3],
    'a literal %' => [['search' => '%'], 0],
    'Mobile Money' => [['payment' => 'Mobile Money'], 3],
    'Cash' => [['payment' => 'Cash'], 8],
    'Cancelled' => [['status' => 'Cancelled'], 2],
    'Completed and Cash' => [['status' => 'Completed', 'payment' => 'Cash'], 7],
    'unknown values' => [['payment' => 'Card', 'status' => 'Refunded'], 11],
    'all' => [['payment' => 'all', 'status' => 'all'], 11],
    'arrays' => [['payment' => ['Cash'], 'search' => ['x']], 11],
]);

test('the search finds a sale by its reference', function () {
    [$admin, , $main] = signedInAs('admin');
    Sale::factory()->create(['organization_id' => $admin->organization_id, 'branch_id' => $main->id, 'user_id' => $admin->id, 'sale_reference' => 'SAL-2026-123456', 'sale_date' => '2026-06-15 09:00:00']);
    Sale::factory()->create(['organization_id' => $admin->organization_id, 'branch_id' => $main->id, 'user_id' => $admin->id, 'sale_reference' => 'SAL-2026-654321', 'sale_date' => '2026-06-15 09:00:00']);

    expect(array_column(rowsOfEveryPage('reports.sales', ['search' => '123456']), 0))->toBe(['SAL-2026-123456']);
});

test('the toolbar: Period, Search, Payment Method, Sale Status and the four actions', function () {
    [, $organization] = signedInAs('admin');

    $html = $this->get(route('reports.sales', ['payment' => 'Mobile Money', 'status' => 'Cancelled', 'search' => 'abc']))->getContent();

    expect($html)->toContain('<form class="report-toolbar" method="GET" action="'.route('reports.sales').'" aria-label="Sales Report filters">')
        ->toMatch('#<select id="reportPeriod" class="form-select" name="period" data-auto-submit data-date-preset>\s*<option value="today"\s*>Today</option>\s*<option value="last7"\s*>Last 7 Days</option>\s*<option value="last30" selected>Last 30 Days</option>\s*<option value="month"\s*>This Month</option>\s*<option value="custom"\s*>Custom Range</option>#')
        ->not->toContain('id="reportFrom"')
        ->not->toContain('As of today')
        ->toContain('value="abc"')
        ->toMatch('#<select id="reportPayment" class="form-select" name="payment" data-auto-submit>\s*<option value="all">All Payments</option>\s*<option value="Cash"\s*>Cash</option>\s*<option value="Mobile Money" selected>Mobile Money</option>#')
        ->toMatch('#<label class="form-label" for="reportStatus">Sale Status</label>\s*<select id="reportStatus" class="form-select" name="status" data-auto-submit>\s*<option value="all">All Statuses</option>\s*<option value="Completed"\s*>Completed</option>\s*<option value="Cancelled" selected>Cancelled</option>#')
        ->toContain('<button type="submit" class="btn btn-outline-primary"><i data-lucide="search" aria-hidden="true"></i>Search</button>')
        ->toContain('<a class="btn btn-outline-primary" href="'.route('reports.sales').'"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset</a>')
        // L17C: Export CSV links to the export of the filters on screen (payment, status, search; the default period adds nothing).
        ->toContain('<a class="btn btn-outline-primary" href="'.e(route('reports.sales.export', ['payment' => 'Mobile Money', 'status' => 'Cancelled', 'search' => 'abc'])).'" data-report-export ')
        ->not->toContain('data-unavailable="Export CSV"')
        ->toContain('<button type="button" class="btn btn-primary" data-report-action="print">')
        ->toContain('assets/js/stock-movement-filters.js')
        ->not->toContain('report-validation');
});

test('Custom Range shows Start Date and End Date, from 1 Jan 2000 to today', function () {
    signedInAs('admin');

    $html = $this->get(route('reports.sales', ['period' => 'custom', 'from' => '2026-05-01']))->getContent();

    expect($html)->toContain('<option value="custom" selected>Custom Range</option>')
        ->toContain('<div class="report-custom-range">')
        ->toContain('<div class="filter-control"><label class="form-label" for="reportFrom">Start Date</label><input id="reportFrom" class="form-control" name="from" type="date" value="2026-05-01" min="2000-01-01" max="2026-06-15" data-custom-range></div>')
        ->toContain('<div class="filter-control"><label class="form-label" for="reportTo">End Date</label><input id="reportTo" class="form-control" name="to" type="date" value="" min="2000-01-01" max="2026-06-15" data-custom-range></div>');
});

test('each period takes the sales inside its Kampala days, to the second', function (array $query, array $dates, string $label) {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    $html = $this->get(route('reports.sales', $query))->assertOk()->getContent();

    expect(array_column(rowsOfEveryPage('reports.sales', $query), 1))->toBe($dates)
        ->and($html)->toContain('<span><strong>Period:</strong> '.e($label).'</span>')
        ->not->toContain('<strong>As of:</strong>');
})->with([
    'today: from 00:00:00, not yesterday 23:59:59' => [['period' => 'today'], ['15 Jun 2026 9:00 AM', '15 Jun 2026 12:00 AM'], 'Today'],
    'last 7 days: from 9 June 00:00:00, not 8 June 23:59:59' => [['period' => 'last7'], ['15 Jun 2026 9:00 AM', '15 Jun 2026 12:00 AM', '14 Jun 2026 11:59 PM', '13 Jun 2026 3:30 PM', '12 Jun 2026 8:00 AM', '10 Jun 2026 12:00 PM', '09 Jun 2026 12:00 AM'], 'Last 7 Days'],
    'this month: from 1 June 00:00:00, not 31 May 23:59:59' => [['period' => 'month'], ['15 Jun 2026 9:00 AM', '15 Jun 2026 12:00 AM', '14 Jun 2026 11:59 PM', '13 Jun 2026 3:30 PM', '12 Jun 2026 8:00 AM', '10 Jun 2026 12:00 PM', '09 Jun 2026 12:00 AM', '08 Jun 2026 11:59 PM', '01 Jun 2026 12:00 AM'], 'This Month'],
    'last 30 days: from 17 May 00:00:00, not 16 May 23:59:59' => [['period' => 'last30'], ['15 Jun 2026 9:00 AM', '15 Jun 2026 12:00 AM', '14 Jun 2026 11:59 PM', '13 Jun 2026 3:30 PM', '12 Jun 2026 8:00 AM', '10 Jun 2026 12:00 PM', '09 Jun 2026 12:00 AM', '08 Jun 2026 11:59 PM', '01 Jun 2026 12:00 AM', '31 May 2026 11:59 PM', '17 May 2026 12:00 AM'], 'Last 30 Days'],
    'custom: both days whole, 23:59:59 of the end day included' => [['period' => 'custom', 'from' => '2026-05-16', 'to' => '2026-05-31'], ['31 May 2026 11:59 PM', '17 May 2026 12:00 AM', '16 May 2026 11:59 PM'], '16 May 2026 – 31 May 2026'],
    'custom: start only' => [['period' => 'custom', 'from' => '2026-06-14'], ['15 Jun 2026 9:00 AM', '15 Jun 2026 12:00 AM', '14 Jun 2026 11:59 PM'], 'From 14 Jun 2026'],
    'custom: end only' => [['period' => 'custom', 'to' => '2026-05-31'], ['31 May 2026 11:59 PM', '17 May 2026 12:00 AM', '16 May 2026 11:59 PM'], 'Up to 31 May 2026'],
    'custom: no dates is every sale' => [['period' => 'custom'], ['15 Jun 2026 9:00 AM', '15 Jun 2026 12:00 AM', '14 Jun 2026 11:59 PM', '13 Jun 2026 3:30 PM', '12 Jun 2026 8:00 AM', '10 Jun 2026 12:00 PM', '09 Jun 2026 12:00 AM', '08 Jun 2026 11:59 PM', '01 Jun 2026 12:00 AM', '31 May 2026 11:59 PM', '17 May 2026 12:00 AM', '16 May 2026 11:59 PM'], 'All dates'],
    'an unreal date is no filter' => [['period' => 'custom', 'from' => '2026-02-30', 'to' => '2026-05-16'], ['16 May 2026 11:59 PM'], 'Up to 16 May 2026'],
    'an unknown preset is Last 30 Days' => [['period' => 'yesterday'], ['15 Jun 2026 9:00 AM', '15 Jun 2026 12:00 AM', '14 Jun 2026 11:59 PM', '13 Jun 2026 3:30 PM', '12 Jun 2026 8:00 AM', '10 Jun 2026 12:00 PM', '09 Jun 2026 12:00 AM', '08 Jun 2026 11:59 PM', '01 Jun 2026 12:00 AM', '31 May 2026 11:59 PM', '17 May 2026 12:00 AM'], 'Last 30 Days'],
]);

test('an impossible custom range shows its message, no rows and zero cards', function (array $dates, string $message) {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    $html = $this->get(route('reports.sales', ['period' => 'custom', ...$dates, 'scope' => 'all']))->assertOk()->getContent();

    expect($html)->toContain('<p class="report-validation" role="alert">'.$message.'</p>')
        ->toContain('No sales found for the selected period and scope.')
        ->toContain('<span>0 results</span>')
        ->and(tableRows($html))->toBe([])
        ->and(statCardValue($html, 'Sales Revenue'))->toBe('UGX 0')
        ->and(statCardValue($html, 'Completed Transactions'))->toBe('0')
        ->and(statCardValue($html, 'Average Sale Value'))->toBe('UGX 0')
        ->and(statCardValue($html, 'Mobile Money'))->toBe('UGX 0');
})->with([
    'start after end' => [['from' => '2026-06-10', 'to' => '2026-06-01'], 'Start date cannot be after end date.'],
    'after today' => [['from' => '2026-06-01', 'to' => '2026-06-16'], 'Dates cannot be after today.'],
    'before 2000' => [['from' => '1999-12-31'], 'Dates cannot be before 1 Jan 2000.'],
]);

test('All Branches: the frozen Branch column after Date / Time, View on the active branch only', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    $html = $this->get(route('reports.sales', ['scope' => 'all', 'search' => 'Walk-in', 'period' => 'custom', 'from' => '2026-06-10', 'to' => '2026-06-10']))->assertOk()->getContent();

    // The same time in three branches: Sales History's order (sale_date, then id, both newest first) still decides, so the
    // newest sale (the Third branch's, created last) comes first; a sale id is unique, so the branch never decides here.
    expect($html)->toContain('<tr><th>Sale Reference</th><th>Date / Time</th><th>Branch</th><th>Customer</th>')
        ->and(array_map(fn (array $row): array => [$row[1], $row[2], $row[8]], tableRows($html)))->toBe([
            ['10 Jun 2026 12:00 PM', 'Third Branch (Inactive)', 'Branch-aware'],
            ['10 Jun 2026 12:00 PM', 'Second Branch', 'Branch-aware'],
            ['10 Jun 2026 12:00 PM', 'Main Branch', 'View'],
        ]);
    $mainSale = Sale::query()->where('branch_id', $main->id)->where('sale_date', '2026-06-10 12:00:00')->sole();
    expect($html)->toContain('href="'.route('sales.show', $mainSale).'" aria-label="View sale '.$mainSale->sale_reference.'"');
});

test('ties on the same date-time across branches keep the id order newest first, then the branch order, across pages', function () {
    [$admin, $organization, $main] = signedInAs('admin');
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    // 10 sales at one time, alternating branches: the id decides first (newest first), the branch never does here.
    $ids = collect(range(1, 10))->map(fn (int $i): int => Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => ($i % 2 ? $main : $second)->id, 'user_id' => $admin->id, 'sale_date' => '2026-06-15 09:00:00'])->id);

    $references = array_column(rowsOfEveryPage('reports.sales', ['scope' => 'all']), 0);

    expect($references)->toBe(Sale::query()->whereIn('id', $ids)->orderByDesc('id')->pluck('sale_reference')->all())
        ->and(count(tableRows($this->get(route('reports.sales', ['scope' => 'all', 'page' => 2]))->getContent())))->toBe(2);
});

test('a page past the end goes to the last page, keeping the filters', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    $this->get(route('reports.sales', ['period' => 'month', 'page' => 9]))->assertRedirect(route('reports.sales', ['period' => 'month', 'page' => 2]));
});

test('the pharmacist sees every seller\'s sales of its branch, never another branch\'s', function () {
    [, $organization, $main] = signedInAs('pharmacist');
    periodReportFixture($organization, $main);

    // scope=all is ignored for the Pharmacist: its branch only, with the Cashier's sales and the other seller's.
    $rows = rowsOfEveryPage('reports.sales', ['scope' => 'all']);

    expect(array_values(array_unique(array_column($rows, 3))))->toEqualCanonicalizing(['Rec Seller', 'Rec Cashier'])
        ->and(count($rows))->toBe(11)
        ->and($this->get(route('reports.sales', ['scope' => 'all']))->getContent())->not->toContain('<th>Branch</th>')->not->toContain('Second Branch');
});

test('one "today" per request: Today is the same day in every branch, even across midnight', function () {
    [$admin, $organization, $main] = signedInAs('admin');
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    foreach ([$main, $second] as $branch) {
        Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'user_id' => $admin->id, 'sale_date' => '2026-06-14 23:30:00']);
        Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'user_id' => $admin->id, 'sale_date' => '2026-06-15 00:00:00']);
    }
    $this->get(route('reports.sales'));   // loads the user's role and organization before the clock trick
    $this->travelTo(Carbon::parse('2026-06-14 23:59:59'));

    // Right after CurrentStock::forRequest() reads "today" (its next query reads the warning days), the clock passes
    // midnight. Every branch must still be counted for the 14th.
    $moved = false;
    DB::listen(function ($query) use (&$moved) {
        if (! $moved && str_contains($query->sql, 'expiry_warning_days')) {
            $moved = true;
            $this->travelTo(Carbon::parse('2026-06-15 00:00:01'));
        }
    });

    $html = $this->get(route('reports.sales', ['scope' => 'all', 'period' => 'today']))->assertOk()->getContent();

    expect($moved)->toBeTrue()
        ->and(array_column(tableRows($html), 1))->toBe(['14 Jun 2026 11:30 PM', '14 Jun 2026 11:30 PM'])
        ->and(statCardValue($html, 'Completed Transactions'))->toBe('2');
});

test('another organization\'s sales never appear, in either scope', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    foreach ([[], ['scope' => 'all'], ['scope' => 'all', 'period' => 'custom']] as $query) {
        $html = $this->get(route('reports.sales', $query))->getContent();
        expect($html)->not->toContain('99,999')->not->toContain('Foreign Branch');
    }
});
