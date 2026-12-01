<?php

use App\Enums\PurchaseStatus;
use App\Models\PurchaseItem;
use App\Models\Supplier;

function purchaseRows(string $html): array
{
    preg_match_all('/<td><strong>(PUR-[0-9-]+)<\/strong><\/td>/', $html, $match);

    return $match[1];
}

test('the list is newest purchase date first, then newest id, 8 to a page', function () {
    [, $organization, $branch] = signedInAs('admin');

    foreach (range(1, 10) as $number) {
        makePurchase($organization, $branch, ['purchase_reference' => 'PUR-2026-'.str_pad((string) $number, 6, '0', STR_PAD_LEFT), 'purchase_date' => '2026-01-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT)]);
    }
    // Same date as number 10: the newer id comes first.
    makePurchase($organization, $branch, ['purchase_reference' => 'PUR-2026-000011', 'purchase_date' => '2026-01-10']);

    $first = purchaseRows($this->get(route('purchases.index'))->getContent());

    expect($first)->toHaveCount(8)
        ->and($first[0])->toBe('PUR-2026-000011')
        ->and($first[1])->toBe('PUR-2026-000010')
        ->and($first[7])->toBe('PUR-2026-000004');

    $html = $this->get(route('purchases.index', ['page' => 2]))->getContent();

    expect(purchaseRows($html))->toBe(['PUR-2026-000003', 'PUR-2026-000002', 'PUR-2026-000001'])
        ->and($html)->toContain('Showing 9–11 of 11 purchases');
});

test('the pager is Previous and Next only and keeps the filters', function () {
    [, $organization, $branch] = signedInAs('admin');
    makePurchase($organization, $branch, ['status' => PurchaseStatus::Cancelled]);
    foreach (range(1, 9) as $ignored) {
        makePurchase($organization, $branch);
    }

    $html = $this->get(route('purchases.index', ['status' => 'Draft']))->getContent();

    expect($html)->toContain('rel="next"')
        ->and($html)->toContain('status=Draft')
        ->and($html)->not->toContain('aria-label="Page 2"');
});

test('the row shows reference, supplier, date, item count, total and status, with exact money', function () {
    [, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Kampala Wholesale']);
    makePurchase($organization, $branch, ['supplier_id' => $supplier->id, 'purchase_reference' => 'PUR-2026-000001', 'purchase_date' => '2026-03-05', 'total_amount' => '4501.55', 'subtotal' => '4501.55']);

    $this->get(route('purchases.index'))
        ->assertSeeInOrder(['PUR-2026-000001', 'Kampala Wholesale', '05 Mar 2026', 'UGX 4,501.55', 'Draft']);
});

test('the item count is the number of lines', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = makePurchase($organization, $branch);
    $purchase->forceFill([])->save();
    PurchaseItem::factory()->count(3)->create(['purchase_id' => $purchase->id]);

    expect($this->get(route('purchases.index'))->getContent())->toMatch('/<td class="numeric">3<\/td>/');
});

test('only a draft has the Receive Stock link, and it opens the receive page', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $draft = makePurchase($organization, $branch, ['purchase_reference' => 'PUR-2026-000001']);
    makePurchase($organization, $branch, ['purchase_reference' => 'PUR-2026-000002', 'status' => PurchaseStatus::Received]);
    makePurchase($organization, $branch, ['purchase_reference' => 'PUR-2026-000003', 'status' => PurchaseStatus::Cancelled]);

    $html = $this->get(route('purchases.index'))->getContent();

    expect(substr_count($html, 'aria-label="Receive '))->toBe(1)
        ->and($html)->toContain('<a class="btn btn-primary" href="'.route('purchases.receive', $draft).'" aria-label="Receive PUR-2026-000001">')
        ->and($html)->not->toContain('data-unavailable="Receive Stock"');
})->with(['admin', 'pharmacist']);

test('search finds a reference or a supplier name, ignores case and treats % and _ literally', function () {
    [, $organization, $branch] = signedInAs('admin');
    $acme = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Acme 100% Pure']);
    $other = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Other Supplies']);
    makePurchase($organization, $branch, ['purchase_reference' => 'PUR-2026-000001', 'supplier_id' => $acme->id]);
    makePurchase($organization, $branch, ['purchase_reference' => 'PUR-2026-000002', 'supplier_id' => $other->id]);

    expect(purchaseRows($this->get(route('purchases.index', ['search' => 'pur-2026-000002']))->getContent()))->toBe(['PUR-2026-000002'])
        ->and(purchaseRows($this->get(route('purchases.index', ['search' => 'acme']))->getContent()))->toBe(['PUR-2026-000001'])
        ->and(purchaseRows($this->get(route('purchases.index', ['search' => '100%']))->getContent()))->toBe(['PUR-2026-000001'])
        ->and(purchaseRows($this->get(route('purchases.index', ['search' => '%']))->getContent()))->toBe(['PUR-2026-000001'])
        ->and(purchaseRows($this->get(route('purchases.index', ['search' => '_']))->getContent()))->toBe([]);
});

test('the status, supplier and date filters work alone and together', function () {
    [, $organization, $branch] = signedInAs('admin');
    $a = Supplier::factory()->create(['organization_id' => $organization->id]);
    $b = Supplier::factory()->create(['organization_id' => $organization->id]);
    makePurchase($organization, $branch, ['purchase_reference' => 'PUR-2026-000001', 'supplier_id' => $a->id, 'purchase_date' => '2026-01-10']);
    makePurchase($organization, $branch, ['purchase_reference' => 'PUR-2026-000002', 'supplier_id' => $b->id, 'purchase_date' => '2026-02-10', 'status' => PurchaseStatus::Cancelled]);
    makePurchase($organization, $branch, ['purchase_reference' => 'PUR-2026-000003', 'supplier_id' => $a->id, 'purchase_date' => '2026-03-10', 'status' => PurchaseStatus::Received]);

    $rows = fn (array $query) => purchaseRows($this->get(route('purchases.index', $query))->getContent());

    expect($rows(['status' => 'Cancelled']))->toBe(['PUR-2026-000002'])
        ->and($rows(['supplier' => $a->id]))->toBe(['PUR-2026-000003', 'PUR-2026-000001'])
        ->and($rows(['from' => '2026-02-10']))->toBe(['PUR-2026-000003', 'PUR-2026-000002'])
        ->and($rows(['to' => '2026-02-10']))->toBe(['PUR-2026-000002', 'PUR-2026-000001'])
        ->and($rows(['from' => '2026-02-10', 'to' => '2026-02-10']))->toBe(['PUR-2026-000002'])
        ->and($rows(['supplier' => $a->id, 'status' => 'Received', 'from' => '2026-03-01']))->toBe(['PUR-2026-000003'])
        ->and($rows(['supplier' => $b->id, 'status' => 'Received']))->toBe([]);
});

test('unknown, foreign or malformed filter values mean no filter and never an error', function (array $query) {
    [, $organization, $branch] = signedInAs('admin');
    makePurchase($organization, $branch, ['purchase_reference' => 'PUR-2026-000001']);
    $foreignSupplier = Supplier::factory()->create();

    $query = array_map(fn ($value) => $value === 'FOREIGN' ? $foreignSupplier->id : $value, $query);

    expect(purchaseRows($this->get(route('purchases.index', $query))->assertOk()->getContent()))->toBe(['PUR-2026-000001']);
})->with([
    'unknown status' => [['status' => 'Nonsense']],
    'all' => [['status' => 'all', 'supplier' => 'all']],
    'array status' => [['status' => ['Draft']]],
    'array search' => [['search' => ['x']]],
    'array supplier' => [['supplier' => ['1']]],
    'a foreign supplier' => [['supplier' => 'FOREIGN']],
    'a negative supplier' => [['supplier' => '-1']],
    'an impossible date' => [['from' => '2026-02-30', 'to' => 'abc']],
    'array dates' => [['from' => ['2026-01-01'], 'to' => ['x']]],
    'a huge page' => [['page' => '1']],
]);

test('a page past the end goes to the last real page', function () {
    [, $organization, $branch] = signedInAs('admin');
    makePurchase($organization, $branch);

    $this->get(route('purchases.index', ['page' => 9]))->assertRedirect(route('purchases.index', ['page' => 1]));
});

test('the empty state, the filtered empty state and the reset link', function () {
    [, $organization, $branch] = signedInAs('admin');

    $this->get(route('purchases.index'))->assertSee('No purchases found.')->assertSee('No purchases match this branch and filter context.')->assertDontSee('Reset Filters');

    makePurchase($organization, $branch);

    $this->get(route('purchases.index', ['status' => 'Cancelled']))->assertSee('No purchases found.')->assertSee('Reset Filters');
    $this->get(route('purchases.index'))->assertDontSee('Reset Filters');
});

test('the supplier filter lists every supplier of the organization, inactive ones too, and nobody elses', function () {
    [, $organization] = signedInAs('admin');
    Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Active One']);
    Supplier::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Inactive One']);
    Supplier::factory()->create(['name' => 'Foreign One']);

    $this->get(route('purchases.index'))->assertSee('Active One')->assertSee('Inactive One')->assertDontSee('Foreign One');
});

test('supplier names and references are escaped', function () {
    [, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => '<script>alert(1)</script>']);
    makePurchase($organization, $branch, ['supplier_id' => $supplier->id]);

    $html = $this->get(route('purchases.index'))->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});
