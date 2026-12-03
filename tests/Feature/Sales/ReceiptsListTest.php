<?php

use App\Enums\PaymentMethod;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/**
 * A receipt numbered like its sale (RCP-2026-00000n for SAL-2026-00000n), so a test can name both.
 *
 * @param  array<string, mixed>  $saleAttributes
 */
function listedReceipt(User $user, int $number, array $saleAttributes = [], ?User $by = null): Receipt
{
    $reference = sprintf('2026-%06d', $number);

    return saleWithReceipt($user, ['sale_reference' => 'SAL-'.$reference, ...$saleAttributes], $by, ['receipt_number' => 'RCP-'.$reference]);
}

test('guests are sent to sign in and an inactive user is signed out', function () {
    $this->get(route('receipts.index'))->assertRedirect(route('login'));

    [$cashier] = signedInAs('cashier');
    $cashier->forceFill(['status' => 'Inactive'])->save();

    $this->get(route('receipts.index'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('the frozen page: title, header, columns, one row per receipt with the sale\'s money and payment', function () {
    [$admin, $organization] = signedInAs('admin');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace Nakato']);
    listedReceipt($admin, 3, ['customer_id' => $customer->id, 'total_amount' => '38112.50', 'payment_method' => PaymentMethod::MobileMoney, 'sale_date' => '2026-06-14 15:05:00']);

    $this->get(route('receipts.index'))
        ->assertOk()
        ->assertSee('<title>Receipts | PharmaCare Pharmacy</title>', false)
        ->assertSeeInOrder(['Sales', 'Receipts', 'View and print completed pharmacy sale receipts.'])
        ->assertSee('<th>Receipt Reference</th><th>Sale Reference</th><th>Date / Time</th><th>Customer</th><th>Processed By</th><th class="numeric">Total</th><th>Payment Method</th>', false)
        ->assertSeeInOrder(['<strong class="sales-reference">RCP-2026-000003</strong>', '<td>SAL-2026-000003</td>', '14 Jun 2026<span class="sales-list-time">3:05 PM</span>',
            'Grace Nakato', e($admin->name), '<strong>UGX 38,112.50</strong>', 'Mobile Money'], false)
        ->assertDontSee('<span class="badge-status danger">Void</span>', false)
        ->assertSee('Showing 1–1 of 1 receipt<', false);
});

test('a walk-in receipt shows Walk-in Customer, and a cancelled sale\'s receipt stays listed with the red Void badge', function () {
    [$cashier] = signedInAs('cashier');
    listedReceipt($cashier, 1);
    listedReceipt($cashier, 2, ['status' => 'Cancelled']);

    $this->get(route('receipts.index'))
        ->assertSee('Walk-in Customer')
        ->assertSee('<strong class="sales-reference">RCP-2026-000002</strong> <span class="badge-status danger">Void</span>', false)
        ->assertDontSee('<strong class="sales-reference">RCP-2026-000001</strong> <span', false);
});

test('the Cashier sees only the receipts of their own sales in the active branch, without the Processed By column', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    listedReceipt($cashier, 1);
    listedReceipt($cashier, 2, by: userWithRole('cashier', $organization, $branch));
    listedReceipt($cashier, 3, by: userWithRole('pharmacist', $organization, $branch));

    $html = $this->get(route('receipts.index'))->getContent();

    expect($html)->toContain('RCP-2026-000001')->not->toContain('RCP-2026-000002')->not->toContain('RCP-2026-000003')
        ->not->toContain('<th>Processed By</th>')->not->toContain(e($cashier->name).'</td>');
});

test('the Administrator and the Pharmacist see every receipt of the active branch, never another branch\'s or organization\'s', function (string $role) {
    [$user, $organization, $branch] = signedInAs($role);
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    listedReceipt($user, 1, by: userWithRole('cashier', $organization, $branch));
    listedReceipt($user, 2, ['branch_id' => $other->id], userWithRole('cashier', $organization, $other));
    Receipt::factory()->create(['receipt_number' => 'RCP-2026-000003']);

    $this->get(route('receipts.index'))->assertSee('RCP-2026-000001')->assertDontSee('RCP-2026-000002')->assertDontSee('RCP-2026-000003');
})->with(['admin', 'pharmacist']);

test('an Administrator who switches branch sees that branch\'s receipts', function () {
    [$admin, $organization] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    listedReceipt($admin, 1);
    listedReceipt($admin, 2, ['branch_id' => $other->id]);

    $this->withSession(['active_branch_id' => $other->id])->get(route('receipts.index'))->assertSee('RCP-2026-000002')->assertDontSee('RCP-2026-000001');
});

test('newest first by issue time, ten to a page with the numbered pager, and a page past the end goes to the last page', function () {
    [$admin] = signedInAs('admin');
    foreach (range(1, 12) as $number) {
        listedReceipt($admin, $number, ['sale_date' => Carbon::parse('2026-06-01 08:00:00')->addHours($number)]);
    }

    $this->get(route('receipts.index'))
        ->assertSeeInOrder(['RCP-2026-000012', 'RCP-2026-000011', 'RCP-2026-000003'])
        ->assertDontSee('RCP-2026-000002')
        ->assertSee('Showing 1–10 of 12 receipts')
        ->assertSee('aria-label="Page 2"', false);
    $this->get(route('receipts.index', ['page' => 2]))->assertSeeInOrder(['RCP-2026-000002', 'RCP-2026-000001'])->assertSee('Showing 11–12 of 12 receipts');
    $this->get(route('receipts.index', ['page' => 9]))->assertRedirect(route('receipts.index', ['page' => 2]));
});

test('two receipts issued at the same second are ordered by id, newest first', function () {
    [$admin] = signedInAs('admin');
    listedReceipt($admin, 1, ['sale_date' => '2026-06-14 09:00:00']);
    listedReceipt($admin, 2, ['sale_date' => '2026-06-14 09:00:00']);

    $this->get(route('receipts.index'))->assertSeeInOrder(['RCP-2026-000002', 'RCP-2026-000001']);
});

test('search covers the receipt number, the sale reference, the customer, the Processed By name and Walk-in Customer, literally', function (string $search, array $found) {
    [$admin, $organization, $branch] = signedInAs('admin');
    $admin->forceFill(['name' => 'Admin Person'])->save();   // a fixed name, so a random one never matches a search
    $seller = userWithRole('cashier', $organization, $branch, ['name' => 'Peter Seller']);
    saleWithReceipt($admin, ['sale_reference' => 'SAL-2026-000051', 'customer_id' => Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace 100% Nakato'])->id], receiptAttributes: ['receipt_number' => 'RCP-2026-000001']);
    saleWithReceipt($admin, ['sale_reference' => 'SAL-2026-000052'], $seller, ['receipt_number' => 'RCP-2026-000002']);
    saleWithReceipt($admin, ['sale_reference' => 'SAL-2026-000053', 'customer_id' => Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace 1000 Nakato'])->id], receiptAttributes: ['receipt_number' => 'RCP-2026-000003']);

    $html = $this->get(route('receipts.index', ['search' => $search]))->getContent();

    foreach (['RCP-2026-000001', 'RCP-2026-000002', 'RCP-2026-000003'] as $number) {
        expect(str_contains($html, $number))->toBe(in_array($number, $found, true), $number);
    }
})->with([
    'receipt number' => ['RCP-2026-000002', ['RCP-2026-000002']],
    'sale reference' => ['000053', ['RCP-2026-000003']],
    'customer' => ['grace', ['RCP-2026-000001', 'RCP-2026-000003']],
    'processed by' => ['peter', ['RCP-2026-000002']],
    'walk-in' => ['walk-in', ['RCP-2026-000002']],
    'a % is literal' => ['100%', ['RCP-2026-000001']],
    'an _ is literal' => ['_', []],
]);

test('the search of the Cashier still shows only their own receipts', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    listedReceipt($cashier, 1);
    listedReceipt($cashier, 2, by: userWithRole('cashier', $organization, $branch));

    $this->get(route('receipts.index', ['search' => 'walk-in']))->assertSee('RCP-2026-000001')->assertDontSee('RCP-2026-000002');
    $this->get(route('receipts.index', ['search' => 'RCP-2026-000002']))->assertSee('No receipts match your search.')->assertDontSee('RCP-2026-000002</strong>', false);
});

test('Payment Method and Status filter, and an unknown value is no filter', function () {
    [$admin] = signedInAs('admin');
    listedReceipt($admin, 1);
    listedReceipt($admin, 2, ['payment_method' => PaymentMethod::MobileMoney]);
    listedReceipt($admin, 3, ['status' => 'Cancelled']);

    $this->get(route('receipts.index', ['payment' => 'Mobile Money']))->assertSee('RCP-2026-000002')->assertDontSee('RCP-2026-000001')->assertDontSee('RCP-2026-000003');
    $this->get(route('receipts.index', ['status' => 'Void']))->assertSee('RCP-2026-000003')->assertDontSee('RCP-2026-000001')->assertDontSee('RCP-2026-000002');
    $this->get(route('receipts.index', ['status' => 'Valid']))->assertSee('RCP-2026-000001')->assertSee('RCP-2026-000002')->assertDontSee('RCP-2026-000003');
    $this->get(route('receipts.index', ['payment' => 'Card', 'status' => ['x']]))->assertSee('Showing 1–3 of 3 receipts');
    $this->get(route('receipts.index', ['status' => 'Cancelled']))->assertSee('Showing 1–3 of 3 receipts');
});

test('the Status filter offers All Statuses, Valid and Void', function () {
    signedInAs('admin');

    $this->get(route('receipts.index', ['status' => 'Void']))
        ->assertSeeInOrder(['<select class="form-select" id="receiptStatus" name="status" data-auto-submit>', '<option value="all">All Statuses</option>', '<option value="Valid" >Valid</option>', '<option value="Void" selected>Void</option>'], false);
});

test('the date presets follow Kampala days on the issue time', function (string $preset, array $found) {
    $this->travelTo(Carbon::parse('2026-06-15 00:00:30'));
    [$admin] = signedInAs('admin');
    $dates = [1 => '2026-05-16 23:59:59', 2 => '2026-05-17 00:00:00', 3 => '2026-06-08 23:59:59', 4 => '2026-06-09 00:00:00', 5 => '2026-06-14 23:59:59', 6 => '2026-06-15 00:00:00'];
    foreach ($dates as $number => $date) {
        listedReceipt($admin, $number, ['sale_date' => $date]);
    }

    $html = $this->get(route('receipts.index', ['date' => $preset]))->getContent();

    foreach (array_keys($dates) as $number) {
        expect(str_contains($html, sprintf('RCP-2026-%06d', $number)))->toBe(in_array($number, $found, true), (string) $number);
    }
})->with([
    'Today' => ['today', [6]],
    'Last 7 Days' => ['7', [4, 5, 6]],
    'Last 30 Days' => ['30', [2, 3, 4, 5, 6]],
]);

test('a custom range includes both whole Kampala days; From after To shows the frozen message and no rows', function () {
    [$admin] = signedInAs('admin');
    listedReceipt($admin, 1, ['sale_date' => '2026-06-09 23:59:59']);
    listedReceipt($admin, 2, ['sale_date' => '2026-06-10 00:00:00']);
    listedReceipt($admin, 3, ['sale_date' => '2026-06-12 23:59:59']);
    listedReceipt($admin, 4, ['sale_date' => '2026-06-13 00:00:00']);

    $this->get(route('receipts.index', ['date' => 'custom', 'from' => '2026-06-10', 'to' => '2026-06-12']))
        ->assertSee('RCP-2026-000002')->assertSee('RCP-2026-000003')->assertDontSee('RCP-2026-000001')->assertDontSee('RCP-2026-000004');
    $this->get(route('receipts.index', ['date' => 'custom', 'from' => '2026-06-12', 'to' => '2026-06-10']))
        ->assertSee('From Date must not be later than To Date.')
        ->assertSee('No receipts match the selected filters.')
        ->assertDontSee('RCP-2026-000002');
});

test('the frozen empty states', function () {
    [$admin] = signedInAs('admin');

    $this->get(route('receipts.index'))->assertSee('No receipts have been generated yet.')->assertSee('Try adjusting the search or filters to view matching records.')->assertDontSee('Reset Filters');

    listedReceipt($admin, 1);

    $this->get(route('receipts.index', ['search' => 'nothing']))->assertSee('No receipts match your search.');
    $this->get(route('receipts.index', ['payment' => 'Mobile Money']))->assertSee('No receipts match the selected filters.')->assertSee('Reset Filters');
});

test('the Cashier who has receipts only of other users sees "No receipts have been generated yet."', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    listedReceipt($cashier, 1, by: userWithRole('cashier', $organization, $branch));

    $this->get(route('receipts.index'))->assertSee('No receipts have been generated yet.')->assertDontSee('RCP-2026-000001');
});

test('the list reads the receipts through the (organization, branch, issued_at) index with no hint for any role', function (string $role) {
    [$user] = signedInAs($role);
    listedReceipt($user, 1);

    $statements = statementsOf(fn () => $this->get(route('receipts.index')));

    $list = collect($statements)->first(fn (string $sql): bool => str_contains($sql, 'from `receipts`') && str_contains($sql, 'limit 10'));
    expect($list)->toContain('order by `issued_at` desc, `id` desc')->not->toContain('force index');
})->with(['admin', 'pharmacist', 'cashier']);

test('customer and user names are escaped', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $seller = userWithRole('cashier', $organization, $branch, ['name' => '<i>Seller</i>']);
    saleWithReceipt($admin, ['customer_id' => Customer::factory()->create(['organization_id' => $organization->id, 'name' => '<script>alert(1)</script>'])->id], $seller);

    $html = $this->get(route('receipts.index'))->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')->not->toContain('<i>Seller</i>')->toContain('&lt;script&gt;');
});

test('the list writes nothing', function () {
    [$admin] = signedInAs('admin');
    listedReceipt($admin, 1);
    listedReceipt($admin, 2, ['status' => 'Cancelled']);
    $before = DB::table('receipts')->orderBy('id')->get()->all();

    $this->get(route('receipts.index', ['search' => 'RCP', 'status' => 'Void']))->assertOk();

    expect(DB::table('receipts')->orderBy('id')->get()->all())->toEqual($before);
});

test('each row has View Receipt, and Print Receipt opening the print page in a new tab; a voided receipt\'s Print is disabled', function () {
    [$admin] = signedInAs('admin');
    $valid = listedReceipt($admin, 1);
    $voided = listedReceipt($admin, 2, ['status' => 'Cancelled']);

    $this->get(route('receipts.index'))
        ->assertSee('<th>Payment Method</th><th class="table-actions">Actions</th>', false)
        ->assertSee('<a class="btn btn-outline-primary sales-action-button" href="'.route('receipts.show', $valid).'" aria-label="View receipt RCP-2026-000001">', false)
        ->assertSee('<a class="btn btn-outline-primary sales-action-button" href="'.route('receipts.print', $valid).'" target="_blank" rel="noopener" aria-label="Print receipt RCP-2026-000001">', false)
        ->assertSee('<a class="btn btn-outline-primary sales-action-button" href="'.route('receipts.show', $voided).'" aria-label="View receipt RCP-2026-000002">', false)
        ->assertSee('<button class="btn btn-outline-primary sales-action-button" type="button" disabled title="A voided receipt cannot be printed." aria-label="Print receipt RCP-2026-000002 unavailable: a voided receipt cannot be printed.">', false)
        ->assertDontSee('href="'.route('receipts.print', $voided).'"', false);
});
