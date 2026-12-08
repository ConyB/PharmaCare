<?php

use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Prescription;
use App\Models\Purchase;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\User;
use App\Services\MedicineService;
use App\Services\SystemSettingService;
use App\Services\UserService;
use App\Support\ActiveBranch;
use App\Support\IntegrityAudit;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * L20A (plan D29): a busy day in two organizations, every workflow through the real services (no factory makes a batch,
 * a movement, a sale or a receipt). At the end the audit is clean for both, the reports and their CSV exports agree with
 * the module pages row for row (expected values read from the page HTML only, through the shared helpers in Pest.php),
 * and no page of one organization (or of the other branch) shows the other's reference numbers or names.
 */

/** Every page of a list, as HTML (page 1, 2, ... until the footer's total is reached; an empty list is one page). */
function htmlOfEveryPage(string $route, array $query = []): string
{
    $html = '';
    $rows = 0;
    $page = 1;

    do {
        $content = test()->get(route($route, [...$query, 'page' => $page++]))->assertOk()->getContent();
        $html .= $content;
        $rows += count(tableRows($content));
        $total = preg_match('#Showing \d+–\d+ of (\d+) #u', $content, $match) === 1 ? (int) $match[1] : 0;
    } while ($rows < $total);

    return $html;
}

/**
 * A busy day in one organization: the audit fixture (Main and Second, everything through the services) plus, on the same
 * day, a second delivery, eight more FEFO sales, a price change and a sale at the new price, a cashier moved to Second who
 * then sells there, a dispensed prescription whose sale is cancelled, and a receipt settings save. Names are prefixed so
 * no other organization can have them.
 *
 * @return array<string, mixed>
 */
function busyDay(string $prefix, bool $busier = false): array
{
    $f = auditFixture();
    $organization = $f['organization'];
    [$main, $second, $admin, $cashier] = [$f['main'], $f['second'], $f['admin'], $f['cashier']];

    $organization->forceFill(['name' => "$prefix Pharmacy Org"])->save();
    $main->forceFill(['name' => "$prefix Main"])->save();
    $second->forceFill(['name' => "$prefix Second"])->save();
    $f['customer']->forceFill(['name' => "$prefix Customer", 'phone' => '+256 7'.ord($prefix[0]).' 123456', 'email' => strtolower($prefix).'.customer@busy.test'])->save();
    $f['supplier']->forceFill(['name' => "$prefix Supplier"])->save();
    foreach (['m1', 'm2', 'm3', 'm4'] as $key) {
        $f[$key]->forceFill(['name' => "$prefix Medicine ".strtoupper($key)])->save();
    }
    foreach (['admin', 'pharmacist', 'cashier'] as $key) {
        $f[$key]->forceFill(['name' => "$prefix ".ucfirst($key)])->save();
    }

    $delivery = receivedPurchase($admin, $main, $f['supplier'], [[$f['m1'], 20, '410.00'], [$f['m3'], 10, '150.00']], [
        0 => [['LOT-B1', 12, now()->addMonths(8)->toDateString()], ['LOT-B2', 8, now()->addMonths(10)->toDateString()]],
    ]);
    $sales = [];
    foreach ([[[$f['m1'], 3]], [[$f['m1'], 4], [$f['m3'], 1]], [[$f['m2'], 1]], [[$f['m1'], 5]], [[$f['m3'], 2]], [[$f['m1'], 2], [$f['m2'], 1]], [[$f['m3'], 1]], [[$f['m1'], 1]]] as $index => $lines) {
        $sales[] = completedSale($index % 2 ? $f['pharmacist'] : $cashier, $main, $lines, $index === 2 ? ['customer_id' => (string) $f['customer']->id] : []);
    }
    cancelSale($admin, $sales[5]);

    // A price change in the middle of the day, then a sale at the new price.
    $m3 = $f['m3']->fresh();
    app(MedicineService::class)->update($m3, $m3->medicine_category_id, [
        'name' => $m3->name, 'generic_name' => $m3->generic_name, 'dosage_form' => $m3->dosage_form, 'strength' => $m3->strength, 'unit' => $m3->unit,
        'selling_price' => '750.00', 'reorder_level' => $m3->reorder_level, 'description' => $m3->description,
    ], null);
    $sales[] = completedSale($cashier, $main, [[$m3->fresh(), 2]]);

    // A cashier moved to Second sells there; their Main sales stay Main's.
    app(UserService::class)->update($admin, $cashier, ['name' => $cashier->name, 'email' => $cashier->email, 'phone' => $cashier->phone, 'username' => $cashier->username], RoleCode::Cashier, $second->id, null);
    $sales[] = completedSale($cashier->fresh(), $second, [[$f['m1'], 2]]);

    // A dispensing sale cancelled the same day: the prescription is Pending again.
    [$prescription, $dispensing] = dispensedPrescription($f['pharmacist'], $main, [[$f['m2'], 1]], $f['customer']);
    cancelSale($admin, $dispensing);

    app(SystemSettingService::class)->updateReceipt($organization->id, ['receipt_header' => "$prefix header", 'receipt_footer' => null]);

    // The busier organization has numbers the other never reaches (every organization numbers from 000001).
    if ($busier) {
        receivedPurchase($admin, $main, $f['supplier'], [[$f['m2'], 4, '1300.00']]);
        adjustmentOf($admin, $f['openingM3'], 'DAMAGED', 1);
        recordedPrescription($f['pharmacist'], $main, [[$f['m1'], 1]]);
        foreach (range(1, 3) as $extra) {
            $sales[] = completedSale($admin, $main, [[$f['m1'], 1]]);
        }
    }

    return [...$f, 'delivery' => $delivery, 'busySales' => $sales, 'cancelledDispensing' => $dispensing, 'reopened' => $prescription->fresh()];
}

/**
 * Every reference number of an organization (in one branch, or all): purchases, adjustments, sales, receipts, prescriptions.
 *
 * @return list<string>
 */
function referencesOf(Organization $organization, ?Branch $branch = null): array
{
    $of = fn (string $table, string $column) => DB::table($table)->where('organization_id', $organization->id)
        ->when($branch !== null, fn ($query) => $query->where('branch_id', $branch->id))
        ->when($table === 'stock_movements', fn ($query) => $query->where('reference_type', 'Adjustment'))
        ->pluck($column)->all();

    return array_values(array_unique([...$of('purchases', 'purchase_reference'), ...$of('stock_movements', 'reference_number'), ...$of('sales', 'sale_reference'), ...$of('receipts', 'receipt_number'), ...$of('prescriptions', 'prescription_reference')]));
}

/**
 * Every row of every business table (the 19 approved tables), as stored.
 *
 * @return array<string, list<array<string, mixed>>>
 */
function businessRows(): array
{
    return collect(['organizations', 'branches', 'roles', 'users', 'medicine_categories', 'medicines', 'suppliers', 'customers', 'purchases', 'purchase_items',
        'medicine_batches', 'prescriptions', 'prescription_items', 'sales', 'sale_items', 'sale_item_batches', 'receipts', 'stock_movements', 'system_settings'])
        ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all()])
        ->all();
}

/** The pages a signed-in user of an organization sees its records on (every page of each list). */
function pagesOfOrganization(): string
{
    $html = '';
    foreach (['dashboard', 'medicines.index', 'stock.index', 'alerts.low-stock', 'alerts.expiry', 'customers.index', 'suppliers.index', 'categories.index', 'users.index', 'branches.index'] as $route) {
        $html .= test()->get(route($route))->assertOk()->getContent();
    }
    foreach (['sales.index' => ['date' => 'all'], 'receipts.index' => ['date' => 'all'], 'purchases.index' => [], 'stock-movements.index' => ['date' => 'all'], 'prescriptions.index' => []] as $route => $query) {
        $html .= htmlOfEveryPage($route, $query);
    }
    foreach (['sales', 'purchases', 'movements', 'inventory', 'low-stock', 'expiry'] as $tab) {
        $html .= htmlOfEveryPage('reports.'.$tab, ['scope' => 'all', 'period' => 'custom']);
    }

    return $html;
}

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-12 08:00:00'));   // Africa/Kampala; the busy day is 15 June (the fixture moves 3 days)
    $this->a = busyDay('Alpha', busier: true);
    $this->travelTo(Carbon::parse('2026-06-12 08:00:00'));
    $this->b = busyDay('Bravo');
});

test('after a busy day in two organizations the audit is clean, the reports and exports equal the pages, and nothing crosses', function () {
    // 1. The audit is clean for both organizations.
    expectAudit($this->a['organization']->id);
    expectAudit($this->b['organization']->id);
    expect(app(IntegrityAudit::class)->organizationIds())->toBe([$this->a['organization']->id, $this->b['organization']->id]);

    // 2. As Alpha's Administrator, in Main: the reports equal the module pages (Current Branch), the cards equal the pages.
    $this->actingAs($this->a['admin']);
    expect(array_map('inventoryAsStockRow', rowsOfEveryPage('reports.inventory')))->toBe(array_map('stockAsInventoryRow', rowsOfEveryPage('stock.index')))
        ->and(rowsOfEveryPage('reports.expiry'))->toBe(array_map('alertWithoutActions', rowsOfEveryPage('alerts.expiry')))
        ->and(array_map('salesReportAsHistoryRow', rowsOfEveryPage('reports.sales', ['period' => 'today'])))->toBe(array_map('historyAsSalesReportRow', rowsOfEveryPage('sales.index', ['date' => 'today'])))
        ->and(array_map('purchaseReportAsListRow', rowsOfEveryPage('reports.purchases', ['period' => 'custom'])))->toBe(array_map('purchaseListAsReportRow', purchaseListRows([])))
        ->and(array_map('movementReportAsLedgerRow', rowsOfEveryPage('reports.movements', ['period' => 'custom'])))->toBe(array_map('ledgerAsMovementReportRow', rowsOfEveryPage('stock-movements.index', ['date' => 'all'])));
    $lowStock = rowsOfEveryPage('reports.low-stock');
    expect($lowStock)->toBe(str_contains($this->get(route('alerts.low-stock'))->getContent(), 'Showing ') ? array_map('alertWithoutActions', rowsOfEveryPage('alerts.low-stock')) : []);

    $todaysSales = $this->get(route('reports.sales', ['period' => 'today']))->getContent();
    $completedToday = rowsOfEveryPage('sales.index', ['date' => 'today', 'status' => 'Completed']);
    expect(statCardValue($todaysSales, 'Sales Revenue'))->toBe(statCardValue($this->get(route('dashboard'))->getContent(), "Today's Sales"))
        ->toBe(Money::ugx(Money::fromCents(rowsMoneyCents($completedToday, 5))))
        ->and(statCardValue($todaysSales, 'Completed Transactions'))->toBe((string) count($completedToday));

    // The alert pages' cards count their own rows.
    $alertCard = fn (string $html, string $label): int => preg_match('#<span>'.preg_quote($label, '#').'</span><strong>(\d+)</strong>#', $html, $match) === 1 ? (int) $match[1] : -1;
    $expiry = $this->get(route('alerts.expiry'))->getContent();
    $low = $this->get(route('alerts.low-stock'))->getContent();
    expect($alertCard($expiry, 'Expired Batches') + $alertCard($expiry, 'Expiring Soon'))->toBe(count(rowsOfEveryPage('alerts.expiry')))
        ->and($alertCard($low, 'Low Stock Medicines') + $alertCard($low, 'Out of Stock Medicines'))->toBe(count($lowStock));

    // 3. Every export equals every page of its report, Current Branch and All Branches (the period covers every date).
    foreach (['sales', 'inventory', 'purchases', 'low-stock', 'expiry', 'movements'] as $tab) {
        foreach ([['period' => 'custom'], ['scope' => 'all', 'period' => 'custom']] as $query) {
            $page = rowsOfEveryPage('reports.'.$tab, $query);
            $export = $this->get(route('reports.'.$tab.'.export', $query));
            // The busy day fills every report; Low Stock only if a medicine fell below its reorder level.
            expect($tab === 'low-stock' || $page !== [])->toBeTrue();

            if ($page === []) {
                $export->assertRedirect();

                continue;
            }
            $file = csvExportRows($export);
            expect($file[0])->toBe(pageHeadersAsCsv($this->get(route('reports.'.$tab, $query))->getContent(), $tab))
                ->and(array_slice($file, 1))->toBe(pageRowsAsCsv($tab, $page, isset($query['scope']) ? null : $this->a['main']->name, $tab === 'inventory' ? inventoryStrengthsOfEveryPage($query) : []));
        }
    }
    expect(rowsOfEveryPage('reports.sales', ['scope' => 'all', 'period' => 'custom']))->not->toBe([]);

    // 4. The detail pages of every record of Alpha's Main open, and no page read in this test changed a business row
    // (the Phase 18 "read-only routes leave state unchanged" check, for the pages no other test reads that way).
    $before = businessRows();
    foreach (Sale::query()->where('branch_id', $this->a['main']->id)->get() as $sale) {
        $this->get(route('sales.show', $sale))->assertOk();
        $this->get(route('receipts.show', $sale->receipt))->assertOk();
    }
    foreach (Purchase::query()->where('branch_id', $this->a['main']->id)->get() as $purchase) {
        $this->get(route('purchases.show', $purchase))->assertOk();
    }
    foreach (Prescription::query()->where('branch_id', $this->a['main']->id)->get() as $prescription) {
        $this->get(route('prescriptions.show', $prescription))->assertOk();
    }
    foreach (Medicine::query()->where('organization_id', $this->a['organization']->id)->get() as $medicine) {
        $this->get(route('medicines.show', $medicine))->assertOk();
        $this->get(route('stock.show', $medicine))->assertOk();
    }
    $this->get(route('customers.show', $this->a['customer']))->assertOk();
    $this->get(route('pos.index'))->assertOk();
    pagesOfOrganization();

    // 5. Nothing of Alpha on Bravo's pages: none of Alpha's reference numbers that Bravo does not also have (every
    // organization numbers from 000001, so the shared ones are Bravo's own), and none of Alpha's names, phone or email.
    $alphaOnly = array_diff(referencesOf($this->a['organization']), referencesOf($this->b['organization']));
    $alphaNames = ['Alpha Pharmacy Org', 'Alpha Main', 'Alpha Second', 'Alpha Customer', 'Alpha Supplier', 'Alpha Medicine', 'Alpha Admin', 'Alpha Pharmacist', 'Alpha Cashier', 'alpha.customer@busy.test', e($this->a['customer']->phone)];
    expect($alphaOnly)->not->toBe([]);

    $this->actingAs($this->b['admin']);
    $bravoPages = pagesOfOrganization();
    expect($bravoPages)->toContain('Bravo Customer')->toContain(e($this->b['busySales'][0]->sale_reference));
    foreach ([...$alphaOnly, ...$alphaNames] as $text) {
        expect($bravoPages)->not->toContain($text);
    }

    // 6. Nothing of Alpha's Main on Alpha's Second's pages (one sequence per organization, so no number is shared).
    $this->actingAs($this->a['admin'])->withSession([ActiveBranch::SESSION_KEY => $this->a['second']->id]);
    $secondPages = '';
    foreach (['sales.index' => ['date' => 'all'], 'receipts.index' => ['date' => 'all'], 'purchases.index' => [], 'stock-movements.index' => ['date' => 'all'], 'prescriptions.index' => []] as $route => $query) {
        $secondPages .= htmlOfEveryPage($route, $query);
    }
    $mainOnly = array_diff(referencesOf($this->a['organization'], $this->a['main']), referencesOf($this->a['organization'], $this->a['second']));
    expect($mainOnly)->not->toBe([])
        ->and($secondPages)->toContain(e(Sale::query()->where('branch_id', $this->a['second']->id)->value('sale_reference')));
    foreach ($mainOnly as $reference) {
        expect($secondPages)->not->toContain($reference);
    }

    expect(businessRows())->toBe($before);
});
