<?php

use App\Enums\PaymentMethod;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/**
 * A sale in this user's organization and branch, made by $by (default: the given user).
 *
 * @param  array<string, mixed>  $attributes
 */
function historySale(User $user, array $attributes = [], ?User $by = null): Sale
{
    return Sale::factory()->create(['organization_id' => $user->organization_id, 'branch_id' => $user->branch_id, 'user_id' => ($by ?? $user)->id, ...$attributes]);
}

test('the frozen page: columns, one row per sale with its item count, money, payment and status, and a View link', function () {
    [$admin, $organization] = signedInAs('admin');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace Nakato']);
    $sale = historySale($admin, ['customer_id' => $customer->id, 'sale_reference' => 'SAL-2026-000003', 'total_amount' => '38112.50', 'payment_method' => PaymentMethod::MobileMoney, 'sale_date' => '2026-06-14 15:05:00']);
    SaleItem::factory()->count(2)->create(['sale_id' => $sale->id]);

    $this->get(route('sales.index'))
        ->assertSee('<title>Sales History | PharmaCare Pharmacy</title>', false)
        ->assertSeeInOrder(['Sales', 'Sales History', 'Review completed and historical pharmacy sales transactions.'])
        ->assertSee('<th>Sale Reference</th><th>Date / Time</th><th>Customer</th><th>Processed By</th><th class="numeric">Items</th><th class="numeric">Total</th><th>Payment Method</th><th>Status</th><th class="table-actions">Actions</th>', false)
        ->assertSeeInOrder(['<strong class="sales-reference">SAL-2026-000003</strong>', '14 Jun 2026<span class="sales-list-time">3:05 PM</span>', 'Grace Nakato', e($admin->name),
            '<td class="numeric">2</td>', '<strong>UGX 38,112.50</strong>', 'Mobile Money', '<span class="badge-status success">Completed</span>'], false)
        ->assertSee('href="'.route('sales.show', $sale).'"', false)
        ->assertSee('Showing 1–1 of 1 sale<', false);
});

test('a walk-in sale shows Walk-in Customer and a cancelled sale the red badge', function () {
    [$cashier] = signedInAs('cashier');
    historySale($cashier);
    historySale($cashier, ['status' => 'Cancelled']);

    $this->get(route('sales.index'))->assertSee('Walk-in Customer')->assertSee('<span class="badge-status danger">Cancelled</span>', false);
});

test('the Cashier sees only their own sales of the active branch, without the Processed By column', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $colleague = userWithRole('cashier', $organization, $branch);
    historySale($cashier, ['sale_reference' => 'SAL-2026-000001']);
    historySale($cashier, ['sale_reference' => 'SAL-2026-000002'], $colleague);

    $html = $this->get(route('sales.index'))->getContent();

    expect($html)->toContain('SAL-2026-000001')->not->toContain('SAL-2026-000002')
        ->not->toContain('<th>Processed By</th>')->not->toContain(e($cashier->name).'</td>');
});

test('the Administrator and the Pharmacist see every sale of the active branch, and never another branch or organization', function (string $role) {
    [$user, $organization, $branch] = signedInAs($role);
    $cashier = userWithRole('cashier', $organization, $branch);
    historySale($user, ['sale_reference' => 'SAL-2026-000001'], $cashier);
    historySale($user, ['sale_reference' => 'SAL-2026-000002', 'branch_id' => Branch::factory()->create(['organization_id' => $organization->id])->id], userWithRole('admin', $organization, null));
    Sale::factory()->create(['sale_reference' => 'SAL-2026-000003']);

    $this->get(route('sales.index'))->assertSee('SAL-2026-000001')->assertDontSee('SAL-2026-000002')->assertDontSee('SAL-2026-000003');
})->with(['admin', 'pharmacist']);

test('an Administrator who switches branch sees that branch\'s sales', function () {
    [$admin, $organization] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    historySale($admin, ['sale_reference' => 'SAL-2026-000001']);
    historySale($admin, ['sale_reference' => 'SAL-2026-000002', 'branch_id' => $other->id]);

    $this->withSession(['active_branch_id' => $other->id])->get(route('sales.index'))->assertSee('SAL-2026-000002')->assertDontSee('SAL-2026-000001');
});

test('newest first, ten to a page with the numbered pager, and a page past the end goes to the last page', function () {
    [$admin] = signedInAs('admin');
    foreach (range(1, 12) as $number) {
        historySale($admin, ['sale_reference' => sprintf('SAL-2026-%06d', $number), 'sale_date' => Carbon::parse('2026-06-01 08:00:00')->addHours($number)]);
    }

    $this->get(route('sales.index'))
        ->assertSeeInOrder(['SAL-2026-000012', 'SAL-2026-000011', 'SAL-2026-000003'])
        ->assertDontSee('SAL-2026-000002')
        ->assertSee('Showing 1–10 of 12 sales')
        ->assertSee('aria-label="Page 2"', false);
    $this->get(route('sales.index', ['page' => 2]))->assertSeeInOrder(['SAL-2026-000002', 'SAL-2026-000001'])->assertSee('Showing 11–12 of 12 sales');
    $this->get(route('sales.index', ['page' => 9]))->assertRedirect(route('sales.index', ['page' => 2]));
});

test('search covers the sale reference, the customer, the Processed By name and Walk-in Customer, literally', function (string $search, array $found) {
    [$admin, $organization, $branch] = signedInAs('admin');
    $admin->forceFill(['name' => 'Admin Person'])->save();   // a fixed name, so a random one never matches a search
    $seller = userWithRole('cashier', $organization, $branch, ['name' => 'Peter Seller']);
    historySale($admin, ['sale_reference' => 'SAL-2026-000001', 'customer_id' => Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace 100% Nakato'])->id]);
    historySale($admin, ['sale_reference' => 'SAL-2026-000002'], $seller);
    historySale($admin, ['sale_reference' => 'SAL-2026-000003', 'customer_id' => Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace 1000 Nakato'])->id]);

    $html = $this->get(route('sales.index', ['search' => $search]))->getContent();

    foreach (['SAL-2026-000001', 'SAL-2026-000002', 'SAL-2026-000003'] as $reference) {
        expect(str_contains($html, $reference))->toBe(in_array($reference, $found, true));
    }
})->with([
    'reference' => ['000002', ['SAL-2026-000002']],
    'customer' => ['grace', ['SAL-2026-000001', 'SAL-2026-000003']],
    'processed by' => ['peter', ['SAL-2026-000002']],
    'walk-in' => ['walk-in', ['SAL-2026-000002']],
    'a % is literal' => ['100%', ['SAL-2026-000001']],
    'an _ is literal' => ['_', []],
]);

test('Payment Method and Status filter, and an unknown value is no filter', function () {
    [$admin] = signedInAs('admin');
    historySale($admin, ['sale_reference' => 'SAL-2026-000001']);
    historySale($admin, ['sale_reference' => 'SAL-2026-000002', 'payment_method' => PaymentMethod::MobileMoney]);
    historySale($admin, ['sale_reference' => 'SAL-2026-000003', 'status' => 'Cancelled']);

    $this->get(route('sales.index', ['payment' => 'Mobile Money']))->assertSee('SAL-2026-000002')->assertDontSee('SAL-2026-000001')->assertDontSee('SAL-2026-000003');
    $this->get(route('sales.index', ['status' => 'Cancelled']))->assertSee('SAL-2026-000003')->assertDontSee('SAL-2026-000001');
    $this->get(route('sales.index', ['payment' => 'Card', 'status' => ['x']]))->assertSee('Showing 1–3 of 3 sales');
});

test('the date presets follow Kampala days', function (string $preset, array $found) {
    $this->travelTo(Carbon::parse('2026-06-15 00:00:30'));
    [$admin] = signedInAs('admin');
    $dates = [
        'SAL-2026-000001' => '2026-05-16 23:59:59', 'SAL-2026-000002' => '2026-05-17 00:00:00',
        'SAL-2026-000003' => '2026-06-08 23:59:59', 'SAL-2026-000004' => '2026-06-09 00:00:00',
        'SAL-2026-000005' => '2026-06-14 23:59:59', 'SAL-2026-000006' => '2026-06-15 00:00:00',
    ];
    foreach ($dates as $reference => $date) {
        historySale($admin, ['sale_reference' => $reference, 'sale_date' => $date]);
    }

    $html = $this->get(route('sales.index', ['date' => $preset]))->getContent();

    foreach (array_keys($dates) as $reference) {
        expect(str_contains($html, $reference))->toBe(in_array($reference, $found, true));
    }
})->with([
    'Today' => ['today', ['SAL-2026-000006']],
    'Last 7 Days' => ['7', ['SAL-2026-000004', 'SAL-2026-000005', 'SAL-2026-000006']],
    'Last 30 Days' => ['30', ['SAL-2026-000002', 'SAL-2026-000003', 'SAL-2026-000004', 'SAL-2026-000005', 'SAL-2026-000006']],
]);

test('a custom range includes both whole days; From after To shows the frozen message and no rows', function () {
    [$admin] = signedInAs('admin');
    historySale($admin, ['sale_reference' => 'SAL-2026-000001', 'sale_date' => '2026-06-09 23:59:59']);
    historySale($admin, ['sale_reference' => 'SAL-2026-000002', 'sale_date' => '2026-06-10 00:00:00']);
    historySale($admin, ['sale_reference' => 'SAL-2026-000003', 'sale_date' => '2026-06-12 23:59:59']);
    historySale($admin, ['sale_reference' => 'SAL-2026-000004', 'sale_date' => '2026-06-13 00:00:00']);

    $this->get(route('sales.index', ['date' => 'custom', 'from' => '2026-06-10', 'to' => '2026-06-12']))
        ->assertSee('SAL-2026-000002')->assertSee('SAL-2026-000003')->assertDontSee('SAL-2026-000001')->assertDontSee('SAL-2026-000004');
    $this->get(route('sales.index', ['date' => 'custom', 'from' => '2026-06-12', 'to' => '2026-06-10']))
        ->assertSee('From Date must not be later than To Date.')
        ->assertSee('No sales match the selected filters.')
        ->assertDontSee('SAL-2026-000002');
});

test('the frozen empty states', function () {
    [$admin] = signedInAs('admin');

    $this->get(route('sales.index'))->assertSee('No sales have been recorded yet.')->assertSee('Try adjusting the search or filters to view matching records.')->assertDontSee('Reset Filters');

    historySale($admin);

    $this->get(route('sales.index', ['search' => 'nothing']))->assertSee('No sales match your search.');
    $this->get(route('sales.index', ['payment' => 'Mobile Money']))->assertSee('No sales match the selected filters.')->assertSee('Reset Filters');
});

test('the Cashier\'s list is read through the (organization, branch, user, sale_date) index; the other roles\' list needs no hint', function (string $role, bool $hinted) {
    [$user] = signedInAs($role);
    historySale($user);
    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->get(route('sales.index'));

    $list = collect(DB::getQueryLog())->pluck('query')->first(fn (string $sql): bool => str_contains($sql, 'from `sales`') && str_contains($sql, 'limit 10'));
    DB::disableQueryLog();
    expect(str_contains($list, 'force index (sales_user_history_index)'))->toBe($hinted);
})->with([
    'cashier' => ['cashier', true],
    'pharmacist' => ['pharmacist', false],
    'admin' => ['admin', false],
]);

test('customer and user names are escaped', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $seller = userWithRole('cashier', $organization, $branch, ['name' => '<i>Seller</i>']);
    historySale($admin, ['customer_id' => Customer::factory()->create(['organization_id' => $organization->id, 'name' => '<script>alert(1)</script>'])->id], $seller);

    $html = $this->get(route('sales.index'))->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')->not->toContain('<i>Seller</i>')->toContain('&lt;script&gt;');
});
