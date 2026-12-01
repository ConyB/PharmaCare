<?php

use App\Enums\PurchaseStatus;
use App\Models\Branch;
use App\Models\Purchase;
use App\Models\Supplier;

/**
 * The purchase data in each row's details JSON, keyed by supplier name.
 *
 * @return array<string, array<string, mixed>>
 */
function supplierHistories(string $html): array
{
    preg_match_all('/data-supplier-details="([^"]*)"/', $html, $matches);

    $histories = [];

    foreach ($matches[1] as $json) {
        $details = json_decode(html_entity_decode($json), true);
        $histories[$details['name']] = $details['purchases'];
    }

    return $histories;
}

test('Total Purchases is the exact UGX sum of the Received purchases of the working branch, and Last Purchase Date the latest of them', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'History Supplier']);
    makePurchase($organization, $branch, ['supplier_id' => $supplier->id, 'status' => PurchaseStatus::Received, 'total_amount' => '1000.10', 'purchase_date' => '2026-02-01']);
    makePurchase($organization, $branch, ['supplier_id' => $supplier->id, 'status' => PurchaseStatus::Received, 'total_amount' => '2000.20', 'purchase_date' => '2026-03-05']);
    makePurchase($organization, $branch, ['supplier_id' => $supplier->id, 'status' => PurchaseStatus::Draft, 'total_amount' => '999999.00', 'purchase_date' => '2026-04-01']);
    makePurchase($organization, $branch, ['supplier_id' => $supplier->id, 'status' => PurchaseStatus::Cancelled, 'total_amount' => '888888.00', 'purchase_date' => '2026-05-01']);

    $history = supplierHistories($this->get(route('suppliers.index'))->getContent())['History Supplier'];

    expect($history['total'])->toBe('UGX 3,000.30')
        ->and($history['last_date'])->toBe('05 Mar 2026')
        ->and($history['count'])->toBe(4)
        ->and($history['branch'])->toBe('Main Branch')
        ->and($history['rows'])->toHaveCount(4);
})->with(['admin', 'pharmacist']);

test('with no Received purchase the figures are dashes (null), never UGX 0, and the list still shows the Draft', function () {
    [, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Draft Only']);
    makePurchase($organization, $branch, ['supplier_id' => $supplier->id, 'purchase_reference' => 'PUR-2026-000001', 'total_amount' => '500.00']);

    $history = supplierHistories($this->get(route('suppliers.index'))->getContent())['Draft Only'];

    expect($history['total'])->toBeNull()->and($history['last_date'])->toBeNull()
        ->and($history['rows'])->toHaveCount(1)
        ->and($history['rows'][0])->toMatchArray(['reference' => 'PUR-2026-000001', 'amount' => 'UGX 500', 'status' => 'Draft', 'status_class' => 'info', 'url' => route('purchases.show', Purchase::first())]);
});

test('the rows are newest first, each with its status, and a long history is cut at 10 with the real count', function () {
    [, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Busy Supplier']);

    foreach (range(1, 12) as $day) {
        makePurchase($organization, $branch, ['supplier_id' => $supplier->id, 'purchase_reference' => 'PUR-2026-'.str_pad((string) $day, 6, '0', STR_PAD_LEFT), 'purchase_date' => '2026-01-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT)]);
    }

    $history = supplierHistories($this->get(route('suppliers.index'))->getContent())['Busy Supplier'];

    expect($history['count'])->toBe(12)
        ->and($history['rows'])->toHaveCount(10)
        ->and($history['rows'][0]['reference'])->toBe('PUR-2026-000012')
        ->and($history['rows'][9]['reference'])->toBe('PUR-2026-000003');
});

test('only the working branch counts: another branch, another supplier and another organization are never included', function () {
    [, $organization, $main] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    $mine = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Mine']);
    $another = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Another']);

    makePurchase($organization, $main, ['supplier_id' => $mine->id, 'status' => PurchaseStatus::Received, 'total_amount' => '100.00']);
    makePurchase($organization, $other, ['supplier_id' => $mine->id, 'status' => PurchaseStatus::Received, 'total_amount' => '7000.00', 'purchase_reference' => 'PUR-2026-000002']);
    makePurchase($organization, $main, ['supplier_id' => $another->id, 'status' => PurchaseStatus::Received, 'total_amount' => '55.00', 'purchase_reference' => 'PUR-2026-000003']);
    Purchase::factory()->received()->create(['supplier_id' => $mine->id, 'total_amount' => '123456.00']);

    $histories = supplierHistories($this->get(route('suppliers.index'))->getContent());
    expect($histories['Mine']['total'])->toBe('UGX 100')->and($histories['Mine']['count'])->toBe(1)
        ->and($histories['Another']['total'])->toBe('UGX 55');

    // After switching branch the same suppliers show the other branch's purchases.
    $this->post(route('branch-context.update'), ['branch_id' => $other->id]);
    $histories = supplierHistories($this->get(route('suppliers.index'))->getContent());

    expect($histories['Mine']['total'])->toBe('UGX 7,000')->and($histories['Mine']['branch'])->toBe('Second Branch')
        ->and($histories['Another']['count'])->toBe(0);
});

test('the pharmacist sees the history of the assigned branch only', function () {
    [, $organization, $main] = signedInAs('pharmacist');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Shared Supplier']);
    makePurchase($organization, $main, ['supplier_id' => $supplier->id, 'status' => PurchaseStatus::Received, 'total_amount' => '10.00']);
    makePurchase($organization, $other, ['supplier_id' => $supplier->id, 'status' => PurchaseStatus::Received, 'total_amount' => '90.00', 'purchase_reference' => 'PUR-2026-000009']);

    $html = $this->get(route('suppliers.index'))->getContent();

    expect(supplierHistories($html)['Shared Supplier']['total'])->toBe('UGX 10')->and($html)->not->toContain('PUR-2026-000009');
});

test('the history costs two purchase queries however many suppliers are on the page', function () {
    [, $organization, $branch] = signedInAs('admin');

    foreach (Supplier::factory()->count(10)->create(['organization_id' => $organization->id]) as $supplier) {
        makePurchase($organization, $branch, ['supplier_id' => $supplier->id]);
    }

    $statements = statementsOf(fn () => $this->get(route('suppliers.index'))->assertOk());

    expect(collect($statements)->filter(fn (string $sql): bool => str_contains($sql, 'from `purchases`'))->count())->toBe(2);
});

test('the modal has the history parts and no longer the prototype notice', function () {
    [, $organization, $branch] = signedInAs('admin');
    Supplier::factory()->create(['organization_id' => $organization->id]);

    $html = $this->get(route('suppliers.index'))->getContent();

    expect($html)->toContain('data-history-total')->toContain('data-history-last')->toContain('data-history-rows')->toContain('Total Purchases')->toContain('Last Purchase Date')
        ->not->toContain('Purchase records will appear here');
});

test('a reference or supplier name with markup cannot break out of the details data', function () {
    [, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => '"><img src=x onerror=alert(1)>']);
    makePurchase($organization, $branch, ['supplier_id' => $supplier->id, 'purchase_reference' => '"><script>alert(2)</script>']);

    $html = $this->get(route('suppliers.index'))->getContent();

    expect($html)->not->toContain('<img src=x')->not->toContain('<script>alert(2)</script>');
});
