<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Sale;
use Illuminate\Support\Carbon;

/*
 * The Reports Overview (L17B, plan D26): /reports, four cards each taken from the report it summarizes (Sales and
 * Purchases for the scope and period; Low Stock and Expiry Alerts "As of today"), the six report links keeping the scope
 * and the period, the frozen note. No Search, no Export CSV, no Print Report.
 */

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** Stock alerts in Main and Second besides the period fixture: a low, an expiring and an expired batch. */
function overviewStockAlerts(Organization $organization, Branch $main, Branch $second): void
{
    $low = Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 10]);
    $expired = Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 5]);
    stockBatch($low, $main, 3, '2026-06-20');
    stockBatch($expired, $second, 4, '2026-06-01');
}

/** The four Overview cards: value and note. */
function overviewCards(string $html): array
{
    return collect(['Sales Revenue', 'Purchases', 'Low Stock', 'Expiry Alerts'])->mapWithKeys(function (string $label) use ($html): array {
        expect(preg_match('#<span class="stat-label">'.preg_quote($label, '#').'</span><strong class="stat-value">([^<]*)</strong>\s*<span class="stat-note">([^<]*)</span>#', $html, $match))->toBe(1);

        return [$label => [$match[1], $match[2]]];
    })->all();
}

test('the Overview: heading "Reports", the toolbar without Search, Export CSV or Print, six report links and the frozen note', function () {
    signedInAs('admin');

    $html = $this->get(route('reports.index'))->assertOk()->getContent();
    preg_match_all('#<a class="report-card-link text-decoration-none" href="([^"]+)">\s*<span><i data-lucide="([^"]+)" aria-hidden="true"></i></span>\s*<span><strong>([^<]+)</strong><small>([^<]+)</small></span>#', $html, $links, PREG_SET_ORDER);

    expect($html)->toContain('<div><h1>Reports</h1><p>Review pharmacy performance, inventory and operational activity.</p></div>')
        ->toContain('<form class="report-toolbar" method="GET" action="'.route('reports.index').'" aria-label="Overview filters">')
        ->toContain('<select id="reportPeriod" class="form-select" name="period" data-auto-submit data-date-preset>')
        ->toContain('<a class="btn btn-outline-primary" href="'.route('reports.index').'"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset</a>')
        // No Search (deliberate difference, D26), no Export CSV (frozen, also since L17C) and no Print Report (frozen), no
        // button back to itself.
        ->not->toContain('name="search"')->not->toContain('data-report-export')->not->toContain('Export CSV')->not->toContain('report-export.js')
        ->not->toContain('data-report-action="print"')
        ->not->toContain('</i>Reports Overview</a>')
        ->toContain(' · Reports Overview</h2>')
        ->toContain('<span><strong>Period:</strong> Last 30 Days</span>')
        ->toContain('<p class="report-overview-note">Reports are analytical views only. “All Branches” is available to Administrators as a reporting scope and never changes the operational branch in the top bar.</p>')
        ->and(array_map(fn (array $link): array => [$link[1], $link[2], $link[3], $link[4]], $links))->toBe([
            [route('reports.sales'), 'trending-up', 'Sales Report', 'Review completed sales using historical transaction totals.'],
            [route('reports.inventory'), 'package', 'Inventory Report', 'Review physical and saleable inventory by branch.'],
            [route('reports.purchases'), 'shopping-cart', 'Purchases Report', 'Review procurement activity and historical purchase totals.'],
            [route('reports.low-stock'), 'triangle-alert', 'Low Stock Report', 'Review medicines requiring replenishment by branch.'],
            [route('reports.expiry'), 'calendar-clock', 'Expiry Report', 'Review batch-level expiry risk and remaining units.'],
            [route('reports.movements'), 'arrow-left-right', 'Stock Movement Report', 'Review the immutable inventory movement ledger.'],
        ]);
});

test('each card equals the figure of the report it summarizes, for both scopes and several periods', function (array $query) {
    [, $organization, $main] = signedInAs('admin');
    $fixture = periodReportFixture($organization, $main);
    overviewStockAlerts($organization, $main, $fixture['second']);

    $cards = overviewCards($this->get(route('reports.index', $query))->getContent());
    $sales = $this->get(route('reports.sales', $query))->getContent();
    $purchases = $this->get(route('reports.purchases', $query))->getContent();
    $lowStock = $this->get(route('reports.low-stock', $query))->getContent();
    $expiry = $this->get(route('reports.expiry', $query))->getContent();
    $transactions = (int) statCardValue($sales, 'Completed Transactions');

    expect($cards)->toBe([
        'Sales Revenue' => [statCardValue($sales, 'Sales Revenue'), $transactions.' completed transaction'.($transactions === 1 ? '' : 's')],
        'Purchases' => [statCardValue($purchases, 'Total Purchases'), statCardValue($purchases, 'Received Purchases').' received in period'],
        'Low Stock' => [(string) ((int) statCardValue($lowStock, 'Low Stock') + (int) statCardValue($lowStock, 'Out of Stock')), 'Branch-specific medicine alerts'],
        'Expiry Alerts' => [statCardValue($expiry, 'Affected Batches'), statCardValue($expiry, 'Units at Risk').' units at risk'],
    ])
        ->and((int) $cards['Low Stock'][0])->toBeGreaterThan(0)
        ->and((int) $cards['Expiry Alerts'][0])->toBeGreaterThan(0);
})->with([
    'last 30 days' => [[]],
    'today' => [['period' => 'today']],
    'all branches, this month' => [['scope' => 'all', 'period' => 'month']],
    'all branches, a custom range' => [['scope' => 'all', 'period' => 'custom', 'from' => '2026-05-16', 'to' => '2026-06-09']],
]);

test('the fixture\'s Last 30 Days figures: completed sales and every purchase of the period', function () {
    [, $organization, $main] = signedInAs('pharmacist');
    periodReportFixture($organization, $main);

    $cards = overviewCards($this->get(route('reports.index'))->getContent());

    expect($cards['Sales Revenue'])->toBe(['UGX 13,701.50', '9 completed transactions'])
        ->and($cards['Purchases'])->toBe(['9', '5 received in period']);
});

test('one completed sale is "1 completed transaction"', function () {
    [$admin, , $main] = signedInAs('admin');
    Sale::factory()->create(['organization_id' => $admin->organization_id, 'branch_id' => $main->id, 'sale_date' => '2026-06-15 09:00:00']);

    expect(overviewCards($this->get(route('reports.index'))->getContent())['Sales Revenue'][1])->toBe('1 completed transaction');
});

test('the six links and the Reports Overview buttons keep the scope and the period', function () {
    signedInAs('admin');
    $kept = ['scope' => 'all', 'period' => 'custom', 'from' => '2026-06-01', 'to' => '2026-06-10'];

    $html = $this->get(route('reports.index', $kept))->getContent();

    foreach (['reports.sales', 'reports.inventory', 'reports.purchases', 'reports.low-stock', 'reports.expiry', 'reports.movements'] as $route) {
        expect($html)->toContain('<a class="report-card-link text-decoration-none" href="'.e(route($route, $kept)).'">');
        expect($this->get(route($route, $kept))->getContent())
            ->toContain('<a class="btn btn-outline-primary" href="'.e(route('reports.index', $kept)).'"><i data-lucide="layout-grid" aria-hidden="true"></i>Reports Overview</a>');
    }
});

test('an invalid period empties the Sales and Purchases cards but keeps the "As of today" Low Stock and Expiry Alerts', function () {
    [, $organization, $main] = signedInAs('admin');
    $fixture = periodReportFixture($organization, $main);
    overviewStockAlerts($organization, $main, $fixture['second']);
    $today = overviewCards($this->get(route('reports.index', ['scope' => 'all']))->getContent());

    $html = $this->get(route('reports.index', ['scope' => 'all', 'period' => 'custom', 'from' => '2026-06-16']))->getContent();
    $cards = overviewCards($html);

    expect($html)->toContain('<p class="report-validation" role="alert">')
        ->and($cards['Sales Revenue'])->toBe(['UGX 0', '0 completed transactions'])
        ->and($cards['Purchases'])->toBe(['0', '0 received in period'])
        ->and($cards['Low Stock'])->toBe($today['Low Stock'])
        ->and($cards['Expiry Alerts'])->toBe($today['Expiry Alerts']);
});

test('the pharmacist sees the Overview of its branch with all six links; its scope=all is ignored', function () {
    [, $organization, $main] = signedInAs('pharmacist');
    periodReportFixture($organization, $main);

    $html = $this->get(route('reports.index', ['scope' => 'all']))->getContent();

    expect(overviewCards($html)['Purchases'])->toBe(['9', '5 received in period'])
        ->and(substr_count($html, 'class="report-card-link'))->toBe(6)
        ->and($html)->toContain('href="'.route('reports.purchases').'"')
        ->toContain('<span><strong>Scope:</strong> '.$main->name.'</span>');
});
