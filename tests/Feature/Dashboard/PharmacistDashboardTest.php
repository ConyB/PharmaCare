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

/** The names matching a pattern, in the order they first appear on a page. */
function namesInPageOrder(string $html, string $pattern): array
{
    preg_match_all($pattern, $html, $matches);

    return array_values(array_unique($matches[0]));
}

test('every pharmacist figure equals its module page, for the active branch only', function () {
    [$pharmacist, $organization, $main] = signedInAs('pharmacist');
    $second = Branch::factory()->create(['organization_id' => $organization->id]);
    [$otherOrganization, $otherBranch] = organizationWithMainBranch('Other Main');
    $low = Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 10]);
    Medicine::factory()->create(['organization_id' => $organization->id, 'status' => 'Inactive']);
    stockBatch($low, $main, 3, '2026-06-20');
    stockBatch($low, $second, 100, '2026-06-25');
    $prescription = fn (string $state = 'Pending', ?Branch $branch = null): Prescription => Prescription::factory()->create([
        'organization_id' => $organization->id, 'branch_id' => ($branch ?? $main)->id, 'status' => $state,
    ]);
    $prescription();
    $prescription();
    $prescription('Processing');
    $prescription('Dispensed');
    $prescription('Cancelled');
    $prescription('Pending', $second);
    Prescription::factory()->create(['organization_id' => $otherOrganization->id, 'branch_id' => $otherBranch->id]);
    $sale = fn (array $attributes): Sale => Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'sale_date' => '2026-06-15 09:00:00', ...$attributes]);
    $sale(['total_amount' => '10000.00', 'user_id' => userWithRole('cashier', $organization, $main)->id]);
    $sale(['total_amount' => '2000.00', 'user_id' => userWithRole('admin', $organization, null)->id]);
    $sale(['total_amount' => '500.50', 'user_id' => $pharmacist->id]);
    $sale(['total_amount' => '3000.00', 'status' => 'Cancelled']);
    Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $second->id, 'total_amount' => '7000.00', 'sale_date' => '2026-06-15 09:00:00']);

    $dashboard = $this->get(route('dashboard'))->getContent();
    $stock = $this->get(route('stock.index'))->getContent();
    $salesToday = $this->get(route('sales.index', ['date' => 'today', 'status' => 'Completed']))->getContent();
    $pending = listFooterTotal($this->get(route('prescriptions.index', ['status' => 'Pending']))->getContent());
    $processing = listFooterTotal($this->get(route('prescriptions.index', ['status' => 'Processing']))->getContent());

    expect(statCardValue($dashboard, 'Active Medicines'))->toBe('1')->toBe(statCardValue($this->get(route('medicines.index'))->getContent(), 'Active Medicines'))
        ->and(statCardValue($dashboard, 'Low Stock Medicines'))->toBe('1')->toBe(statCardValue($stock, 'Low Stock Medicines'))
        ->and(statCardValue($dashboard, 'Expiring Batches'))->toBe('1')->toBe(statCardValue($stock, 'Expiring Batches'))
        ->and(statCardValue($dashboard, 'Pending Prescriptions'))->toBe('3')->toBe((string) ($pending + $processing));
    // Every seller's sales of the branch, as the Pharmacist's Sales History shows them.
    expect(statCardValue($dashboard, "Today's Pharmacy Sales"))->toBe('UGX 12,500.50')
        ->and($dashboard)->toContain('<span class="stat-note">3 completed transactions</span>')
        ->and(listFooterTotal($salesToday))->toBe(3)
        ->and(listedMoneyCents($salesToday))->toBe(1250050);
});

test('Pending Prescriptions lists the four newest Pending or Processing prescriptions in the list order, with links', function () {
    [, $organization, $main] = signedInAs('pharmacist');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace Nakato']);
    $make = fn (string $reference, string $date, string $status = 'Pending', array $more = []): Prescription => Prescription::factory()->create([
        'organization_id' => $organization->id, 'branch_id' => $main->id, 'prescription_reference' => $reference, 'prescription_date' => $date, 'status' => $status, ...$more,
    ]);
    $make('PRE-2026-000001', '2026-06-01');
    $make('PRE-2026-000002', '2026-06-10', 'Processing', ['customer_id' => $customer->id, 'prescriber_name' => 'Dr. Okello']);
    $make('PRE-2026-000003', '2026-06-12');
    $make('PRE-2026-000004', '2026-06-12');   // the same date as 000003: the higher id comes first
    $make('PRE-2026-000005', '2026-06-14', 'Dispensed');
    $make('PRE-2026-000006', '2026-06-15', 'Cancelled');
    $make('PRE-2026-000007', '2026-06-08');

    $dashboard = $this->get(route('dashboard'))->getContent();
    // The list is paged at 5: read both pages, in order.
    preg_match_all('#class="prescription-reference">(PRE-[0-9-]+)<#', $this->get(route('prescriptions.index'))->getContent().$this->get(route('prescriptions.index', ['page' => 2]))->getContent(), $list);
    $openInListOrder = array_values(array_diff($list[1], ['PRE-2026-000005', 'PRE-2026-000006']));

    expect(dashboardLinkedReferences($dashboard, 'PRE'))->toBe(['PRE-2026-000004', 'PRE-2026-000003', 'PRE-2026-000002', 'PRE-2026-000007'])
        ->toBe(array_slice($openInListOrder, 0, 4));
    expect($dashboard)->toMatch('#<a href="'.preg_quote(route('prescriptions.show', Prescription::firstWhere('prescription_reference', 'PRE-2026-000002')), '#').'" class="reference text-decoration-none">PRE-2026-000002</a></td>\s*<td>Grace Nakato</td>\s*<td>Dr. Okello</td>\s*<td>10 Jun 2026</td>\s*<td><span class="badge-status info">Processing</span></td>#')
        ->toMatch('#PRE-2026-000004</a></td>\s*<td>Walk-in / unlinked</td>#');
});

test('a prescription returned to Pending by a sale cancellation counts again', function () {
    [$pharmacist, , $main] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [2]);
    stockBatch($prescription->items->sole()->medicine, $main, 10, '2027-01-01');
    $before = statCardValue($this->get(route('dashboard'))->getContent(), 'Pending Prescriptions');
    $this->post(route('prescriptions.dispense.store', $prescription), dispensePayload($prescription));
    $dispensed = statCardValue($this->get(route('dashboard'))->getContent(), 'Pending Prescriptions');
    $this->actingAs(userWithRole('admin', $pharmacist->organization, $main))
        ->patch(route('sales.cancel', Sale::sole()), ['reason' => 'Wrong item or quantity', 'note' => '', 'form_complete' => '1']);

    $returned = $this->actingAs($pharmacist)->get(route('dashboard'))->getContent();

    expect([$before, $dispensed])->toBe(['1', '0'])
        ->and(statCardValue($returned, 'Pending Prescriptions'))->toBe('1')
        ->and(dashboardLinkedReferences($returned, 'PRE'))->toBe([$prescription->prescription_reference]);
});

test('the Expiry Alerts and Low Stock tables are the first four rows of the alert pages', function () {
    [, $organization, $main] = signedInAs('pharmacist');
    foreach ([['Exp Med A', '2026-06-25', 5], ['Exp Med B', '2026-06-01', 2], ['Exp Med C', '2026-06-18', 7], ['Exp Med D', '2026-06-10', 9], ['Exp Med E', '2026-07-10', 4]] as $index => [$name, $expiry, $remaining]) {
        // Inactive: Expiry Alerts lists every medicine's batches, Low Stock only Active medicines, so the tables stay apart.
        $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => $name, 'status' => 'Inactive']);
        stockBatch($medicine, $main, $remaining, $expiry, ['batch_number' => 'EXP-'.$index]);
    }
    foreach ([['Low Med A', 6], ['Low Med B', 0], ['Low Med C', 2], ['Low Med D', 0], ['Low Med E', 9]] as $index => [$name, $remaining]) {
        $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => $name, 'reorder_level' => 10]);
        if ($remaining > 0) {
            stockBatch($medicine, $main, $remaining, '2027-06-01');
        }
    }

    $dashboard = $this->get(route('dashboard'))->getContent();
    $expiryPage = $this->get(route('alerts.expiry'))->getContent();
    $lowPage = $this->get(route('alerts.low-stock'))->getContent();

    expect(namesInPageOrder($dashboard, '#Exp Med [A-E]#'))->toBe(['Exp Med B', 'Exp Med D', 'Exp Med C', 'Exp Med A'])
        ->toBe(array_slice(namesInPageOrder($expiryPage, '#Exp Med [A-E]#'), 0, 4))
        ->and(namesInPageOrder($dashboard, '#Low Med [A-E]#'))->toBe(['Low Med B', 'Low Med D', 'Low Med C', 'Low Med A'])
        ->toBe(array_slice(namesInPageOrder($lowPage, '#Low Med [A-E]#'), 0, 4));
    expect($dashboard)->toMatch('#<td>Exp Med B</td>\s*<td><span class="reference">EXP-1</span></td>\s*<td class="numeric">2</td>\s*<td>01 Jun 2026</td>\s*<td><span class="badge-status danger">Expired</span></td>#')
        ->toMatch('#<td>Exp Med C</td>\s*<td><span class="reference">EXP-2</span></td>\s*<td class="numeric">7</td>\s*<td>18 Jun 2026</td>\s*<td><span class="badge-status warning">Expiring Soon</span></td>#')
        ->toMatch('#<td>Low Med C</td>\s*<td class="numeric">2</td>\s*<td class="numeric">10</td>\s*<td><span class="badge-status warning">Low Stock</span></td>#')
        ->toMatch('#<td>Low Med B</td>\s*<td class="numeric">0</td>\s*<td class="numeric">10</td>\s*<td><span class="badge-status danger">Out of Stock</span></td>#');
});

test('Recent Receiving shows the same three Received purchases as the administrator, with lines, time and links', function () {
    [$pharmacist, $organization, $main] = signedInAs('pharmacist');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Acme Supplies']);
    $received = fn (string $reference, string $receivedAt, array $lines) => Purchase::factory()->received()->withItems($lines)->create([
        'organization_id' => $organization->id, 'branch_id' => $main->id, 'supplier_id' => $supplier->id, 'purchase_reference' => $reference, 'received_at' => $receivedAt,
    ]);
    $received('PUR-2026-000001', '2026-06-10 08:00:00', [[2, '1000.00']]);
    $newest = $received('PUR-2026-000002', '2026-06-14 11:00:00', [[2, '1000.00'], [3, '500.00']]);
    $received('PUR-2026-000003', '2026-06-12 08:00:00', [[1, '1000.00']]);
    $received('PUR-2026-000004', '2026-06-09 08:00:00', [[1, '1000.00']]);
    makePurchase($organization, $main, ['purchase_reference' => 'PUR-2026-000005']);   // Draft

    $pharmacistView = $this->get(route('dashboard'))->getContent();
    $adminView = $this->actingAs(userWithRole('admin', $organization, $main))->get(route('dashboard'))->getContent();

    expect(dashboardLinkedReferences($pharmacistView, 'PUR'))->toBe(['PUR-2026-000002', 'PUR-2026-000003', 'PUR-2026-000001'])
        ->toBe(dashboardLinkedReferences($adminView, 'PUR'));
    expect($pharmacistView)->toMatch('#<strong><a href="'.preg_quote(route('purchases.show', $newest), '#').'" class="reference text-decoration-none">PUR-2026-000002</a></strong>\s*<span>Acme Supplies · 2 medicine lines</span>\s*</div>\s*<span class="compact-list-value"><time datetime="[^"]+">14 Jun, 11:00 AM</time>#')
        ->toContain('Acme Supplies · 1 medicine line</span>')
        ->not->toContain('PUR-2026-000005');
});

test('names are escaped in every pharmacist table', function () {
    [$pharmacist, $organization, $main] = signedInAs('pharmacist');
    $name = "<script>alert(1)</script> O'Brien";
    stockBatch(Medicine::factory()->create(['organization_id' => $organization->id, 'name' => $name, 'reorder_level' => 10]), $main, 3, '2026-06-20');
    prescriptionFor($pharmacist, [1], ['prescriber_name' => $name, 'customer_id' => Customer::factory()->create(['organization_id' => $organization->id, 'name' => $name])->id]);
    Purchase::factory()->received()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'supplier_id' => Supplier::factory()->create(['organization_id' => $organization->id, 'name' => $name])->id]);

    $dashboard = $this->get(route('dashboard'))->getContent();

    // The medicine twice (Expiry Alerts, Low Stock), the customer and the prescriber, the supplier.
    expect($dashboard)->not->toContain('<script>alert(1)</script>')
        ->and(substr_count($dashboard, '&lt;script&gt;alert(1)&lt;/script&gt; O&#039;Brien'))->toBe(5);
});

test('the pharmacist dashboard runs the same queries for one row as for four, and summary() once', function () {
    [$pharmacist, $organization, $main] = signedInAs('pharmacist');
    $addRows = function (int $count) use ($pharmacist, $organization, $main): void {
        foreach (range(1, $count) as $ignored) {
            $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 10]);
            stockBatch($medicine, $main, 3, '2026-06-20');
            prescriptionFor($pharmacist, [1], ['customer_id' => Customer::factory()->create(['organization_id' => $organization->id])->id]);
            Purchase::factory()->received()->withItems()->create(['organization_id' => $organization->id, 'branch_id' => $main->id]);
        }
    };
    $addRows(1);
    $this->get(route('dashboard'));   // loads the signed-in user's role and organization once
    $one = statementsOf(fn () => $this->get(route('dashboard')));
    $addRows(3);

    $four = statementsOf(fn () => $this->get(route('dashboard')));

    expect(count($four))->toBe(count($one))
        ->and(collect($four)->filter(fn (string $sql): bool => str_contains($sql, 'saleable_units')))->toHaveCount(1);
});
