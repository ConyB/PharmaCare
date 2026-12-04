<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Models\SystemSetting;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala, 30 warning days by default
});

test('every administrator figure equals its module page, for the active branch only', function () {
    [, $organization, $main] = signedInAs('admin');
    $second = Branch::factory()->create(['organization_id' => $organization->id]);
    [$otherOrganization, $otherBranch] = organizationWithMainBranch('Other Main');
    $cashier = userWithRole('cashier', $organization, $main);
    $low = Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 10]);
    Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 10]);   // no batch: Out of Stock
    $plenty = Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 10]);
    Medicine::factory()->create(['organization_id' => $organization->id, 'status' => 'Inactive']);
    $foreign = Medicine::factory()->create(['organization_id' => $otherOrganization->id]);
    stockBatch($low, $main, 3, '2026-06-20');          // Low Stock, Expiring Soon
    stockBatch($plenty, $main, 50, '2027-06-01');
    stockBatch($plenty, $main, 4, '2026-06-01');       // Expired
    stockBatch($low, $second, 100, '2026-06-25');      // another branch
    stockBatch($foreign, $otherBranch, 7, '2026-06-18');
    $sale = fn (array $attributes): Sale => Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'user_id' => $cashier->id, 'sale_date' => '2026-06-15 09:00:00', ...$attributes]);
    $sale(['total_amount' => '10000.00']);
    $sale(['total_amount' => '2500.50']);
    $sale(['total_amount' => '5000.00', 'status' => 'Cancelled']);
    Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $second->id, 'total_amount' => '7000.00', 'sale_date' => '2026-06-15 09:00:00']);
    Sale::factory()->create(['organization_id' => $otherOrganization->id, 'branch_id' => $otherBranch->id, 'total_amount' => '9000.00', 'sale_date' => '2026-06-15 09:00:00']);

    $dashboard = $this->get(route('dashboard'))->getContent();
    $medicines = $this->get(route('medicines.index'))->getContent();
    $stock = $this->get(route('stock.index'))->getContent();
    $lowAlerts = $this->get(route('alerts.low-stock'))->getContent();
    $expiryAlerts = $this->get(route('alerts.expiry'))->getContent();
    $salesToday = $this->get(route('sales.index', ['date' => 'today', 'status' => 'Completed']))->getContent();
    $alertFigure = fn (string $html, string $label): string => preg_match('#<strong>(\d+) '.preg_quote($label, '#').'</strong>#', $html, $match) ? $match[1] : 'missing';
    $alertPageCard = fn (string $html, string $label): string => preg_match('#<div><span>'.preg_quote($label, '#').'</span><strong>(\d+)</strong>#', $html, $match) ? $match[1] : 'missing';

    expect(statCardValue($dashboard, 'Active Medicines'))->toBe('3')->toBe(statCardValue($medicines, 'Active Medicines'))
        ->and(statCardValue($dashboard, 'Saleable Stock'))->toBe('53')->toBe(statCardValue($stock, 'Total Saleable Units'))
        ->and(statCardValue($dashboard, 'Low Stock Medicines'))->toBe('1')->toBe(statCardValue($stock, 'Low Stock Medicines'))
        ->and(statCardValue($dashboard, 'Expiring Batches'))->toBe('1')->toBe(statCardValue($stock, 'Expiring Batches'));
    expect(statCardValue($dashboard, "Today's Sales"))->toBe('UGX 12,500.50')
        ->and($dashboard)->toContain('<span class="stat-note">2 completed transactions</span>')
        ->and(listFooterTotal($salesToday))->toBe(2)
        ->and(listedMoneyCents($salesToday))->toBe(1250050);
    expect($alertFigure($dashboard, 'Expired Batches'))->toBe('1')->toBe($alertPageCard($expiryAlerts, 'Expired Batches'))
        ->and($alertFigure($dashboard, 'Out of Stock'))->toBe('1')->toBe($alertPageCard($lowAlerts, 'Out of Stock Medicines'))
        ->and($alertFigure($dashboard, 'Low Stock Items'))->toBe('1')->toBe($alertPageCard($lowAlerts, 'Low Stock Medicines'))
        ->and($alertFigure($dashboard, 'Expiring Soon'))->toBe('1')->toBe($alertPageCard($expiryAlerts, 'Expiring Soon'));
});

test('Recent Sales shows the first five Completed rows of Sales History, newest first, with the cashier and the time', function () {
    [, $organization, $main] = signedInAs('admin');
    $cashier = userWithRole('cashier', $organization, $main, ['name' => 'Cara Cashier']);
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace Nakato']);
    $make = fn (string $reference, string $at, array $more = []): Sale => Sale::factory()->create([
        'organization_id' => $organization->id, 'branch_id' => $main->id, 'user_id' => $cashier->id, 'sale_reference' => $reference, 'sale_date' => $at, ...$more,
    ]);
    $make('SAL-2026-000001', '2026-06-10 08:00:00');
    $make('SAL-2026-000002', '2026-06-12 08:00:00');
    $make('SAL-2026-000003', '2026-06-13 14:30:00', ['customer_id' => $customer->id, 'payment_method' => 'Mobile Money', 'total_amount' => '25000.50']);
    $make('SAL-2026-000004', '2026-06-14 08:00:00');
    $make('SAL-2026-000005', '2026-06-14 08:00:00');   // the same time as 000004: the higher id comes first
    $make('SAL-2026-000006', '2026-06-15 09:05:00');
    $make('SAL-2026-000007', '2026-06-15 09:30:00', ['status' => 'Cancelled']);   // the newest, but cancelled
    Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => Branch::factory()->create(['organization_id' => $organization->id])->id, 'sale_reference' => 'SAL-2026-000008', 'sale_date' => '2026-06-15 09:45:00']);

    $dashboard = $this->get(route('dashboard'))->getContent();
    preg_match_all('#class="sales-reference">(SAL-[0-9-]+)<#', $this->get(route('sales.index', ['status' => 'Completed']))->getContent(), $history);

    expect(dashboardLinkedReferences($dashboard, 'SAL'))->toBe(['SAL-2026-000006', 'SAL-2026-000005', 'SAL-2026-000004', 'SAL-2026-000003', 'SAL-2026-000002'])
        ->toBe(array_slice($history[1], 0, 5));
    expect($dashboard)->toMatch('#SAL-2026-000003</a></td>\s*<td>Grace Nakato</td>\s*<td>Cara Cashier</td>\s*<td>Mobile Money</td>\s*<td class="numeric">UGX 25,000.50</td>\s*<td><time datetime="2026-06-13T14:30:00\+03:00">13 Jun, 2:30 PM</time>\s*</td>\s*<td><span class="badge-status success">Completed</span></td>#')
        ->toMatch('#SAL-2026-000006</a></td>\s*<td>Walk-in Customer</td>\s*<td>Cara Cashier</td>\s*<td>Cash</td>\s*<td class="numeric">UGX 10,000</td>\s*<td><time datetime="[^"]+">15 Jun, 9:05 AM</time>\s*</td>#');
});

test('Recent Purchases shows the three newest Received purchases of the branch by received date, never a Draft or a Cancelled one', function () {
    [$admin, $organization, $main] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Acme Supplies']);
    $received = fn (string $reference, string $receivedAt, array $more = []): Purchase => Purchase::factory()->received()->create([
        'organization_id' => $organization->id, 'branch_id' => $main->id, 'supplier_id' => $supplier->id, 'created_by' => $admin->id,
        'purchase_reference' => $reference, 'purchase_date' => '2026-06-01', 'received_at' => $receivedAt, 'total_amount' => '150000.00', ...$more,
    ]);
    $received('PUR-2026-000001', '2026-06-10 08:00:00');
    $received('PUR-2026-000002', '2026-06-14 11:00:00', ['purchase_date' => '2026-06-02']);
    $received('PUR-2026-000003', '2026-06-12 08:00:00', ['purchase_date' => '2026-06-14']);   // a newer purchase date does not move it up
    $received('PUR-2026-000004', '2026-06-14 11:00:00');   // the same time as 000002: the higher id comes first
    makePurchase($organization, $main, ['purchase_reference' => 'PUR-2026-000005', 'purchase_date' => '2026-06-15']);   // Draft
    Purchase::factory()->cancelled()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'purchase_reference' => 'PUR-2026-000006', 'purchase_date' => '2026-06-15']);
    Purchase::factory()->received()->create(['organization_id' => $organization->id, 'branch_id' => Branch::factory()->create(['organization_id' => $organization->id])->id, 'purchase_reference' => 'PUR-2026-000007', 'received_at' => '2026-06-15 09:00:00']);

    $dashboard = $this->get(route('dashboard'))->getContent();
    $receivedList = $this->get(route('purchases.index', ['status' => 'Received']))->getContent();

    expect(dashboardLinkedReferences($dashboard, 'PUR'))->toBe(['PUR-2026-000004', 'PUR-2026-000002', 'PUR-2026-000003']);
    foreach (['PUR-2026-000004', 'PUR-2026-000002', 'PUR-2026-000003'] as $reference) {
        expect($receivedList)->toContain('<td><strong>'.$reference.'</strong></td>');
    }
    expect($dashboard)->toMatch('#PUR-2026-000002</a></td>\s*<td>Acme Supplies</td>\s*<td>02 Jun 2026</td>\s*<td class="numeric">UGX 150,000</td>\s*<td><span class="badge-status success">Received</span></td>#')
        ->not->toContain('PUR-2026-000005')->not->toContain('PUR-2026-000006')->not->toContain('PUR-2026-000007')->not->toContain('PUR-2026-000001');
});

test('the administrator gets the sale link on Recent Sales and the purchase link on Recent Purchases', function () {
    [$admin, $organization, $main] = signedInAs('admin');
    $sale = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'sale_date' => '2026-06-15 09:00:00']);
    $purchase = Purchase::factory()->received()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'created_by' => $admin->id]);

    $dashboard = $this->get(route('dashboard'))->getContent();

    expect($dashboard)->toContain('<a href="'.route('sales.show', $sale).'" class="reference text-decoration-none">'.$sale->sale_reference.'</a>')
        ->toContain('<a href="'.route('purchases.show', $purchase).'" class="reference text-decoration-none">'.$purchase->purchase_reference.'</a>');
});

test('Top Selling sums the units of Completed sales in the last 30 days, top four, ties by name', function () {
    [, $organization, $main] = signedInAs('admin');
    $medicine = fn (string $name): Medicine => Medicine::factory()->create(['organization_id' => $organization->id, 'name' => $name]);
    [$paracetamol, $cough, $zinc, $amoxicillin, $ibuprofen] = array_map($medicine, ['Paracetamol', 'Cough Syrup', 'Zinc', 'Amoxicillin', 'Ibuprofen']);
    $sale = function (string $at, array $lines, array $more = []) use ($organization, $main): void {
        $sale = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'sale_date' => $at, ...$more]);
        foreach ($lines as [$medicine, $quantity]) {
            SaleItem::factory()->create(['sale_id' => $sale->id, 'medicine_id' => $medicine->id, 'quantity' => $quantity]);
        }
    };
    $sale('2026-06-15 09:00:00', [[$paracetamol, 5], [$amoxicillin, 1], [$ibuprofen, 1]]);
    $sale('2026-06-01 12:00:00', [[$paracetamol, 2], [$zinc, 4]]);
    $sale('2026-05-17 00:00:00', [[$cough, 4]]);                     // day 29 (today - 29): counts
    $sale('2026-05-16 23:59:59', [[$ibuprofen, 50]]);                // day 30: outside the window
    $sale('2026-06-15 09:30:00', [[$ibuprofen, 40]], ['status' => 'Cancelled']);
    $sale('2026-06-15 09:40:00', [[$ibuprofen, 30]], ['branch_id' => Branch::factory()->create(['organization_id' => $organization->id])->id]);

    $dashboard = $this->get(route('dashboard'))->getContent();
    preg_match_all('#class="sales-reference">(SAL-[0-9-]+)<#', $this->get(route('sales.index', ['date' => '30', 'status' => 'Completed']))->getContent(), $window);
    $unitsInWindow = fn (Medicine $medicine): int => (int) SaleItem::query()->whereIn('sale_id', Sale::query()->whereIn('sale_reference', $window[1])->select('id'))->where('medicine_id', $medicine->id)->sum('quantity');

    expect($dashboard)->toMatch('#<span class="compact-rank">1</span>\s*<div class="compact-list-copy"><strong>Paracetamol</strong><span>Units sold, last 30 days</span></div>\s*<span class="compact-list-value">7 units</span>.*?'
        .'<span class="compact-rank">2</span>\s*<div class="compact-list-copy"><strong>Cough Syrup</strong>.*?4 units</span>.*?'
        .'<span class="compact-rank">3</span>\s*<div class="compact-list-copy"><strong>Zinc</strong>.*?4 units</span>.*?'
        .'<span class="compact-rank">4</span>\s*<div class="compact-list-copy"><strong>Amoxicillin</strong>.*?<span class="compact-list-value">1 unit</span>#s')
        ->not->toContain('Ibuprofen')
        ->and($unitsInWindow($paracetamol))->toBe(7)
        ->and($unitsInWindow($cough))->toBe(4)
        ->and($unitsInWindow($ibuprofen))->toBe(1);
});

test('a cancelled sale leaves Today\'s Sales, Recent Sales and Top Selling', function () {
    [, $organization, $main] = signedInAs('admin');
    $sale = Sale::factory()->cancelled()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'sale_date' => '2026-06-15 09:00:00']);
    SaleItem::factory()->create(['sale_id' => $sale->id, 'quantity' => 3]);

    $dashboard = $this->get(route('dashboard'))->getContent();

    expect(statCardValue($dashboard, "Today's Sales"))->toBe('UGX 0')
        ->and($dashboard)->toContain('<span class="stat-note">0 completed transactions</span>')
        ->toContain('<strong>No recent sales.</strong>')
        ->toContain('<strong>No sales yet.</strong>')
        ->not->toContain($sale->sale_reference);
});

test('the notes follow system_settings and use the singular for one', function () {
    [, $organization, $main] = signedInAs('admin');
    SystemSetting::factory()->for($organization)->create(['expiry_warning_days' => 45]);
    Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'sale_date' => '2026-06-15 09:00:00']);

    expect($this->get(route('dashboard'))->getContent())->toContain('<span class="stat-note">Within 45 days</span>')
        ->toContain('<span class="stat-note">1 completed transaction</span>');

    SystemSetting::query()->where('organization_id', $organization->id)->update(['expiry_warning_days' => 1]);

    expect($this->get(route('dashboard'))->getContent())->toContain('<span class="stat-note">Within 1 day</span>');
});

test('names are escaped in every administrator table', function () {
    [$admin, $organization, $main] = signedInAs('admin');
    $name = "<script>alert(1)</script> O'Brien";
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => $name]);
    $sale = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'customer_id' => $customer->id, 'sale_date' => '2026-06-15 09:00:00']);
    SaleItem::factory()->create(['sale_id' => $sale->id, 'medicine_id' => Medicine::factory()->create(['organization_id' => $organization->id, 'name' => $name])->id]);
    Purchase::factory()->received()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'created_by' => $admin->id, 'supplier_id' => Supplier::factory()->create(['organization_id' => $organization->id, 'name' => $name])->id]);

    $dashboard = $this->get(route('dashboard'))->getContent();

    expect($dashboard)->not->toContain('<script>alert(1)</script>')
        ->and(substr_count($dashboard, '&lt;script&gt;alert(1)&lt;/script&gt; O&#039;Brien'))->toBe(3);
});

test('the administrator dashboard runs the same queries for one row as for five, and summary() once', function () {
    [$admin, $organization, $main] = signedInAs('admin');
    $addRows = function (int $count) use ($admin, $organization, $main): void {
        foreach (range(1, $count) as $ignored) {
            $sale = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'sale_date' => '2026-06-15 09:00:00',
                'customer_id' => Customer::factory()->create(['organization_id' => $organization->id])->id]);
            SaleItem::factory()->create(['sale_id' => $sale->id]);
            Purchase::factory()->received()->withItems()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'created_by' => $admin->id]);
        }
    };
    $addRows(1);
    // The first request also loads the signed-in user's role and organization, which stay on the acting user afterwards.
    $this->get(route('dashboard'));
    $one = statementsOf(fn () => $this->get(route('dashboard')));
    $addRows(4);

    $five = statementsOf(fn () => $this->get(route('dashboard')));

    expect(count($five))->toBe(count($one))
        ->and(collect($five)->filter(fn (string $sql): bool => str_contains($sql, 'saleable_units')))->toHaveCount(1)
        ->and(collect($five)->filter(fn (string $sql): bool => str_contains($sql, 'expiring_batches')))->toHaveCount(1);
});
