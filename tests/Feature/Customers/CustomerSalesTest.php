<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Sale;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/**
 * The same customer's sales in two branches, by two users: three Completed in the main branch (two by the given user),
 * one Completed in another branch and one Cancelled in the main branch.
 *
 * @return array{0: Customer, 1: array<string, Sale>}
 */
function customerWithSales($user, Organization $organization, Branch $main): array
{
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace Nakato']);
    $colleague = userWithRole('cashier', $organization, $main);
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $sale = fn (array $attributes): Sale => Sale::factory()->withReceipt()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'customer_id' => $customer->id, ...$attributes]);

    return [$customer, [
        'own old' => $sale(['user_id' => $user->id, 'sale_reference' => 'SAL-2026-000001', 'total_amount' => '1000.00', 'sale_date' => '2026-06-01 09:00:00']),
        'own new' => $sale(['user_id' => $user->id, 'sale_reference' => 'SAL-2026-000002', 'total_amount' => '2500.50', 'sale_date' => '2026-06-10 14:30:00']),
        'colleague' => $sale(['user_id' => $colleague->id, 'sale_reference' => 'SAL-2026-000003', 'total_amount' => '4000.00', 'sale_date' => '2026-06-12 11:00:00']),
        'other branch' => $sale(['branch_id' => $other->id, 'user_id' => userWithRole('admin', $organization, null)->id, 'sale_reference' => 'SAL-2026-000004', 'total_amount' => '8000.00', 'sale_date' => '2026-06-14 16:00:00']),
        'cancelled' => $sale(['user_id' => $user->id, 'sale_reference' => 'SAL-2026-000005', 'total_amount' => '900.00', 'sale_date' => '2026-06-14 17:00:00', 'status' => 'Cancelled']),
    ]];
}

test('the list shows the Completed purchase count, total spent and last purchase the role may see, and the Sales button', function (string $role, string $count, string $total, string $last, string $when) {
    [$user, $organization, $branch] = signedInAs($role);
    customerWithSales($user, $organization, $branch);

    $this->get(route('customers.index'))
        ->assertSee('<td class="numeric"><strong>'.$count.'</strong><span class="customer-spend">'.$total.'</span></td>', false)
        ->assertSee('<strong>'.$last.'</strong><span class="customer-address">'.$when.'</span>', false)
        ->assertSee('aria-label="View sales history for Grace Nakato"', false)
        ->assertSee('<span>Sales</span>', false);
})->with([
    // The Administrator sees every branch of the organization; Cancelled never counts.
    'admin' => ['admin', '4', 'UGX 15,500.50', 'SAL-2026-000004', '14 Jun 2026 4:00 PM'],
    'pharmacist' => ['pharmacist', '3', 'UGX 7,500.50', 'SAL-2026-000003', '12 Jun 2026 11:00 AM'],
    'cashier' => ['cashier', '2', 'UGX 3,500.50', 'SAL-2026-000002', '10 Jun 2026 2:30 PM'],
]);

test('a customer without a visible sale shows the frozen zero figures and no Sales button', function () {
    [, $organization] = signedInAs('cashier');
    Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'New Customer']);
    Sale::factory()->create(['organization_id' => $organization->id, 'customer_id' => Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Zed Elsewhere'])->id]);

    $this->get(route('customers.index'))
        ->assertSee('<td class="numeric"><strong>0</strong><span class="customer-spend">UGX 0</span></td>', false)
        ->assertSee('No completed sales')
        ->assertDontSee('<span>Sales</span>', false);
});

test('only Cancelled sales still give the Sales button but no completed figures', function () {
    [$user, $organization, $branch] = signedInAs('pharmacist');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);
    Sale::factory()->cancelled()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id]);

    $this->get(route('customers.index'))
        ->assertSee('<td class="numeric"><strong>0</strong><span class="customer-spend">UGX 0</span></td>', false)
        ->assertSee('No completed sales')
        ->assertSee('<span>Sales</span>', false);
});

test('the details page shows the cards and the sales the role may see, newest first, with the receipt number linking to its receipt', function (string $role, array $references, string $count, string $total) {
    [$user, $organization, $branch] = signedInAs($role);
    [$customer, $sales] = customerWithSales($user, $organization, $branch);

    $response = $this->get(route('customers.show', $customer))
        ->assertSee('<span>Completed Purchases</span><strong>'.$count.'</strong>', false)
        ->assertSee('<span>Total Spent</span><strong>'.$total.'</strong>', false)
        ->assertSee('<span>'.count($references).' '.(count($references) === 1 ? 'record' : 'records').'</span>', false)
        ->assertSeeInOrder($references);

    foreach ($sales as $sale) {
        if (in_array($sale->sale_reference, $references, true)) {
            $response->assertSee('href="'.route('sales.show', $sale).'"', false);
        } else {
            $response->assertDontSee($sale->sale_reference);
        }
    }
    $receipt = $sales['own new']->receipt;
    $response->assertSee('<td><a class="btn btn-link customer-table-link" href="'.route('receipts.show', $receipt).'">'.$receipt->receipt_number.'</a></td>', false)
        ->assertSee('<td>—</td>', false);   // the Cancelled sale has no receipt shown
})->with([
    'admin' => ['admin', ['SAL-2026-000005', 'SAL-2026-000004', 'SAL-2026-000003', 'SAL-2026-000002', 'SAL-2026-000001'], '4', 'UGX 15,500.50'],
    'pharmacist' => ['pharmacist', ['SAL-2026-000005', 'SAL-2026-000003', 'SAL-2026-000002', 'SAL-2026-000001'], '3', 'UGX 7,500.50'],
    'cashier' => ['cashier', ['SAL-2026-000005', 'SAL-2026-000002', 'SAL-2026-000001'], '2', 'UGX 3,500.50'],
]);

test('the Last Purchase card shows the newest Completed sale\'s time and reference', function () {
    [$user, $organization, $branch] = signedInAs('pharmacist');
    [$customer] = customerWithSales($user, $organization, $branch);

    $this->get(route('customers.show', $customer))
        ->assertSee('<span>Last Purchase</span><strong>12 Jun 2026 11:00 AM</strong><small>SAL-2026-000003</small>', false);
});

test('a customer without sales keeps the empty Sales History, with zero figures', function () {
    [, $organization] = signedInAs('admin');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);

    $this->get(route('customers.show', $customer))
        ->assertSee('<span>Completed Purchases</span><strong>0</strong>', false)
        ->assertSee('<span>Total Spent</span><strong>UGX 0</strong>', false)
        ->assertSee('<span>Last Purchase</span><strong>—</strong><small>No completed sales</small>', false)
        ->assertSee('<span>0 records</span>', false)
        ->assertSee('No sales have been recorded for this customer yet.');
});

test('the customer sales table is paged at ten, newest first', function () {
    [$user, $organization, $branch] = signedInAs('admin');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);
    foreach (range(1, 12) as $number) {
        Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'sale_reference' => sprintf('SAL-2026-%06d', $number), 'sale_date' => Carbon::parse('2026-06-01 08:00:00')->addHours($number)]);
    }

    $this->get(route('customers.show', $customer))
        ->assertSee('<span>12 records</span>', false)
        ->assertSeeInOrder(['SAL-2026-000012', 'SAL-2026-000003'])
        ->assertDontSee('SAL-2026-000002')
        ->assertSee('Showing 1–10 of 12 sales');
    $this->get(route('customers.show', [$customer, 'page' => 2]))->assertSeeInOrder(['SAL-2026-000002', 'SAL-2026-000001']);
});

test('another organization\'s sales never count', function () {
    [, $organization] = signedInAs('admin');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);
    $foreign = Organization::factory()->create();
    Sale::factory()->create(['organization_id' => $foreign->id, 'customer_id' => $customer->id, 'sale_reference' => 'SAL-2026-000099']);

    $this->get(route('customers.show', $customer))->assertSee('<span>Completed Purchases</span><strong>0</strong>', false)->assertDontSee('SAL-2026-000099');
});
