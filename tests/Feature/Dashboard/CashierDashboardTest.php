<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala, 30 warning days by default
});

test('every cashier figure equals its module page: own sales and receipts only, in the active branch', function () {
    [$cashier, $organization, $main] = signedInAs('cashier');
    $colleague = userWithRole('cashier', $organization, $main);
    $second = Branch::factory()->create(['organization_id' => $organization->id]);
    [$otherOrganization, $otherBranch] = organizationWithMainBranch('Other Main');
    $low = Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 10]);
    Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 10]);   // no batch: Out of Stock
    stockBatch($low, $main, 3, '2027-01-01');
    stockBatch($low, $second, 100, '2027-01-01');
    $own = fn (array $attributes = []) => saleWithReceipt($cashier, ['sale_date' => '2026-06-15 09:00:00', ...$attributes]);
    $own(['total_amount' => '10000.00']);
    $own(['total_amount' => '2500.50']);
    $own(['total_amount' => '4000.00', 'status' => 'Cancelled']);          // its receipt is void
    $own(['total_amount' => '900.00', 'sale_date' => '2026-06-14 23:59:59']);   // yesterday
    saleWithReceipt($cashier, ['sale_date' => '2026-06-15 09:00:00', 'total_amount' => '7000.00'], by: $colleague);
    Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $second->id, 'user_id' => $cashier->id, 'total_amount' => '6000.00', 'sale_date' => '2026-06-15 09:00:00']);
    Sale::factory()->create(['organization_id' => $otherOrganization->id, 'branch_id' => $otherBranch->id, 'total_amount' => '9000.00', 'sale_date' => '2026-06-15 09:00:00']);

    $dashboard = $this->get(route('dashboard'))->getContent();
    $salesToday = $this->get(route('sales.index', ['date' => 'today', 'status' => 'Completed']))->getContent();
    $receiptsToday = $this->get(route('receipts.index', ['date' => 'today', 'status' => 'Valid']))->getContent();
    $lowAlerts = $this->get(route('alerts.low-stock'))->getContent();
    $alertPageCard = fn (string $html, string $label): int => preg_match('#<div><span>'.preg_quote($label, '#').'</span><strong>(\d+)</strong>#', $html, $match) ? (int) $match[1] : -1;

    expect(statCardValue($dashboard, "Today's Sales"))->toBe('UGX 12,500.50')
        ->and(listedMoneyCents($salesToday))->toBe(1250050)
        ->and(statCardValue($dashboard, 'Transactions'))->toBe('2')->toBe((string) listFooterTotal($salesToday))
        ->and(statCardValue($dashboard, 'Receipts Generated'))->toBe('2')->toBe((string) listFooterTotal($receiptsToday))
        ->and(statCardValue($dashboard, 'Low Stock Awareness'))->toBe('2')
        ->toBe((string) ($alertPageCard($lowAlerts, 'Low Stock Medicines') + $alertPageCard($lowAlerts, 'Out of Stock Medicines')))
        ->and($dashboard)->toContain('<strong>1 Out of Stock</strong>')->toContain('<strong>1 Low Stock Medicines</strong>');
});

test('Recent Sales and Recent Receipts list the cashier\'s own newest five, valid receipts only, as their module pages do', function () {
    [$cashier, $organization, $main] = signedInAs('cashier');
    $colleague = userWithRole('cashier', $organization, $main);
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace Nakato']);
    $make = fn (int $number, string $at, array $more = []) => saleWithReceipt($cashier, ['sale_reference' => sprintf('SAL-2026-%06d', $number), 'sale_date' => $at, ...$more],
        receiptAttributes: ['receipt_number' => sprintf('RCP-2026-%06d', $number), 'issued_at' => $at]);
    $make(1, '2026-06-10 08:00:00');
    $make(2, '2026-06-12 08:00:00');
    $make(3, '2026-06-13 14:30:00', ['customer_id' => $customer->id, 'payment_method' => 'Mobile Money', 'total_amount' => '25000.50']);
    $make(4, '2026-06-14 08:00:00');
    $make(5, '2026-06-14 08:00:00');   // the same time as 4: the higher id comes first
    $make(6, '2026-06-15 09:05:00');
    $make(7, '2026-06-15 09:30:00', ['status' => 'Cancelled']);   // the newest, but cancelled: its receipt is void
    saleWithReceipt($cashier, ['sale_reference' => 'SAL-2026-000008', 'sale_date' => '2026-06-15 09:45:00'], by: $colleague, receiptAttributes: ['receipt_number' => 'RCP-2026-000008']);

    $dashboard = $this->get(route('dashboard'))->getContent();
    preg_match_all('#class="sales-reference">(SAL-[0-9-]+)<#', $this->get(route('sales.index', ['status' => 'Completed']))->getContent(), $history);
    preg_match_all('#class="sales-reference">(RCP-[0-9-]+)<#', $this->get(route('receipts.index', ['status' => 'Valid']))->getContent(), $receipts);
    $newest = ['SAL-2026-000006', 'SAL-2026-000005', 'SAL-2026-000004', 'SAL-2026-000003', 'SAL-2026-000002'];

    // The Recent Sales table comes first, then the sale column of Recent Receipts.
    expect(array_slice(dashboardLinkedReferences($dashboard, 'SAL'), 0, 5))->toBe($newest)->toBe(array_slice($history[1], 0, 5))
        ->and(dashboardLinkedReferences($dashboard, 'RCP'))->toBe(['RCP-2026-000006', 'RCP-2026-000005', 'RCP-2026-000004', 'RCP-2026-000003', 'RCP-2026-000002'])
        ->toBe(array_slice($receipts[1], 0, 5))
        ->and(array_slice(dashboardLinkedReferences($dashboard, 'SAL'), 5))->toBe($newest);
    // No Cashier column: the row goes from the customer straight to the payment.
    expect($dashboard)->toMatch('#SAL-2026-000003</a></td>\s*<td>Grace Nakato</td>\s*<td>Mobile Money</td>\s*<td class="numeric">UGX 25,000.50</td>\s*<td><time datetime="2026-06-13T14:30:00\+03:00">13 Jun, 2:30 PM</time>\s*</td>\s*<td><span class="badge-status success">Completed</span></td>#')
        ->toMatch('#RCP-2026-000003</a></td>\s*<td><a href="[^"]+" class="reference text-decoration-none">SAL-2026-000003</a></td>\s*<td>Grace Nakato</td>\s*<td class="numeric">UGX 25,000.50</td>\s*<td><time datetime="2026-06-13T14:30:00\+03:00">13 Jun, 2:30 PM</time>\s*</td>#')
        ->not->toContain('<th>Cashier</th>')
        ->not->toContain('000007')->not->toContain('000008')->not->toContain('000001');
});

test('the cashier gets the receipt link and the sale link on a Recent Receipts row, and both open', function () {
    [$cashier] = signedInAs('cashier');
    $receipt = saleWithReceipt($cashier, ['sale_date' => '2026-06-15 09:00:00']);

    $dashboard = $this->get(route('dashboard'))->getContent();

    expect($dashboard)->toMatch('#<td><a href="'.preg_quote(route('receipts.show', $receipt), '#').'" class="reference text-decoration-none">'.$receipt->receipt_number.'</a></td>\s*'
        .'<td><a href="'.preg_quote(route('sales.show', $receipt->sale), '#').'" class="reference text-decoration-none">'.$receipt->sale->sale_reference.'</a></td>#');
    $this->get(route('receipts.show', $receipt))->assertOk();
    $this->get(route('sales.show', $receipt->sale))->assertOk();
});

test('the cashier dashboard shows no purchase, supplier, cost or prescription data and never queries prescriptions', function () {
    [$cashier, $organization, $main] = signedInAs('cashier');
    $admin = userWithRole('admin', $organization, null);
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Hidden Supplier Ltd']);
    $purchase = Purchase::factory()->received()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'supplier_id' => $supplier->id, 'created_by' => $admin->id, 'received_at' => '2026-06-15 08:00:00']);
    $prescription = Prescription::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'status' => 'Pending']);
    stockBatch(Medicine::factory()->create(['organization_id' => $organization->id]), $main, 5, '2027-01-01', ['purchase_cost' => '1234.00']);
    saleWithReceipt($cashier, ['sale_date' => '2026-06-15 09:00:00']);
    $this->get(route('dashboard'));

    $statements = statementsOf(fn () => $this->get(route('dashboard')));
    $dashboard = $this->get(route('dashboard'))->getContent();

    expect(collect($statements)->filter(fn (string $sql): bool => preg_match('#`(prescriptions|prescription_items|purchases|purchase_items|suppliers)`#', $sql) === 1))->toBeEmpty()
        ->and($dashboard)->not->toContain($purchase->purchase_reference)->not->toContain('Hidden Supplier Ltd')
        ->not->toContain($prescription->prescription_reference)->not->toContain('1,234')
        ->not->toContain('Supplier')->not->toContain('Purchase')->not->toContain('Prescription');
});

test('names are escaped in every cashier table', function () {
    [$cashier, $organization] = signedInAs('cashier');
    $name = "<script>alert(1)</script> O'Brien";
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => $name]);
    saleWithReceipt($cashier, ['sale_date' => '2026-06-15 09:00:00', 'customer_id' => $customer->id]);

    $dashboard = $this->get(route('dashboard'))->getContent();

    expect($dashboard)->not->toContain('<script>alert(1)</script>')
        ->and(substr_count($dashboard, '&lt;script&gt;alert(1)&lt;/script&gt; O&#039;Brien'))->toBe(2);
});

test('the cashier\'s Recent Sales reads through sales_user_history_index, as Sales History does (plan D20)', function () {
    [$cashier] = signedInAs('cashier');
    saleWithReceipt($cashier, ['sale_date' => '2026-06-15 09:00:00']);

    $statements = statementsOf(fn () => $this->get(route('dashboard')));

    expect(collect($statements)->filter(fn (string $sql): bool => preg_match('/force index \(`?sales_user_history_index`?\).*limit 5/i', $sql) === 1))->toHaveCount(1);
});

test('the cashier dashboard runs the same queries for one row as for five, and summary() once', function () {
    [$cashier, $organization] = signedInAs('cashier');
    $addRows = function (int $count) use ($cashier, $organization): void {
        foreach (range(1, $count) as $ignored) {
            saleWithReceipt($cashier, ['sale_date' => '2026-06-15 09:00:00', 'customer_id' => Customer::factory()->create(['organization_id' => $organization->id])->id]);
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
