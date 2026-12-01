<?php

use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Support\PurchaseFieldRules;

/**
 * Posts a purchase and returns [response]. The workspace has one supplier and one medicine.
 *
 * @param  array<string, mixed>  $overrides
 * @param  list<array{0: int|string, 1: int|string, 2: string}>|null  $items
 */
function tryPurchase(array $overrides = [], ?array $items = null): array
{
    [, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);

    // 'MED' in a dataset stands for the workspace's medicine (its id is only known here).
    $rows = array_map(fn (array $row): array => [$row[0] === 'MED' ? $medicine->id : $row[0], $row[1], $row[2]], $items ?? [['MED', 2, '1000']]);

    $payload = purchasePayload($supplier->id, $rows, $branch->id, $overrides);

    $response = test()->from(route('purchases.create'))->post(route('purchases.store'), $payload);

    return [$response];
}

test('the header fields have the frozen messages', function (array $overrides, string $field, string $message) {
    [$response] = tryPurchase($overrides);

    $response->assertRedirect(route('purchases.create'))->assertSessionHasErrors([$field => $message]);
    expect(Purchase::count())->toBe(0);
})->with([
    'no supplier' => [['supplier_id' => ''], 'supplier_id', 'Choose a valid supplier.'],
    'supplier is text' => [['supplier_id' => 'abc'], 'supplier_id', 'Choose a valid supplier.'],
    'supplier is an array' => [['supplier_id' => ['1']], 'supplier_id', 'Choose a valid supplier.'],
    'supplier does not exist' => [['supplier_id' => '999999'], 'supplier_id', 'Choose a valid supplier.'],
    'no date' => [['purchase_date' => ''], 'purchase_date', 'Purchase date is required.'],
    'not a date' => [['purchase_date' => 'tomorrow'], 'purchase_date', 'Enter a valid purchase date.'],
    'an impossible date' => [['purchase_date' => '2026-02-30'], 'purchase_date', 'Enter a valid purchase date.'],
    'a date as an array' => [['purchase_date' => ['2026-01-01']], 'purchase_date', 'Enter a valid purchase date.'],
    'a date in the future' => [['purchase_date' => '2999-01-01'], 'purchase_date', 'Purchase date cannot be in the future.'],
    'a very old date' => [['purchase_date' => '1999-12-31'], 'purchase_date', 'Purchase date cannot be before 1 January 2000.'],
    'invoice over 100' => [['supplier_invoice_number' => str_repeat('a', 101)], 'supplier_invoice_number', 'Invoice number must not exceed 100 characters.'],
    'invoice as an array' => [['supplier_invoice_number' => ['x']], 'supplier_invoice_number', 'Invoice number must not exceed 100 characters.'],
    'notes over 1000' => [['notes' => str_repeat('a', 1001)], 'notes', 'Notes must not exceed 1000 characters.'],
    'notes as an array' => [['notes' => ['x']], 'notes', 'Notes must not exceed 1000 characters.'],
]);

test('the boundary values of the header are accepted', function (array $overrides) {
    [$response] = tryPurchase($overrides);

    $response->assertRedirect()->assertSessionHasNoErrors();
    expect(Purchase::count())->toBe(1);
})->with([
    'today' => [['purchase_date' => now()->toDateString()]],
    'the earliest date' => [['purchase_date' => '2000-01-01']],
    'an invoice of 100' => [['supplier_invoice_number' => str_repeat('a', 100)]],
    'no invoice and no notes' => [['supplier_invoice_number' => '', 'notes' => '']],
    'notes of 1000' => [['notes' => str_repeat('a', 1000)]],
]);

test('an inactive, a foreign or an unknown supplier is refused', function () {
    [, $organization, $branch] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    $inactive = Supplier::factory()->inactive()->create(['organization_id' => $organization->id]);
    $foreign = Supplier::factory()->create();

    foreach ([$inactive, $foreign] as $supplier) {
        $this->from(route('purchases.create'))->post(route('purchases.store'), purchasePayload($supplier->id, [[$medicine->id, 1, '10']], $branch->id))
            ->assertSessionHasErrors(['supplier_id' => 'Choose a valid supplier.']);
    }

    expect(Purchase::count())->toBe(0);
});

test('the item rows have one frozen message under the table', function (array $items) {
    [$response] = tryPurchase([], $items);

    $response->assertRedirect(route('purchases.create'))->assertSessionHasErrors(['items' => PurchaseFieldRules::ITEMS_MESSAGE]);
    expect(Purchase::count())->toBe(0);
})->with([
    'a quantity of zero' => [[['MED', 0, '10']]],
    'a negative quantity' => [[['MED', '-1', '10']]],
    'a fractional quantity' => [[['MED', '1.5', '10']]],
    'an exponent quantity' => [[['MED', '1e3', '10']]],
    'a text quantity' => [[['MED', 'abc', '10']]],
    'an empty quantity' => [[['MED', '', '10']]],
    'a quantity with spaces inside' => [[['MED', '1 0', '10']]],
    'a negative cost' => [[['MED', 1, '-1']]],
    'an exponent cost' => [[['MED', 1, '1e3']]],
    'a cost with three decimals' => [[['MED', 1, '10.123']]],
    'a text cost' => [[['MED', 1, 'abc']]],
    'an empty cost' => [[['MED', 1, '']]],
    'a cost with a comma' => [[['MED', 1, '1,000']]],
    'a cost of 14 whole digits' => [[['MED', 1, '10000000000000']]],
    'no medicine' => [[['', 1, '10']]],
    'a medicine that does not exist' => [[['99999999', 1, '10']]],
    'a medicine id of text' => [[['abc', 1, '10']]],
    'the same medicine twice' => [[['MED', 1, '10'], ['MED', 2, '20']]],
]);

test('a foreign or an inactive medicine is refused', function () {
    [, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $inactive = Medicine::factory()->inactive()->create(['organization_id' => $organization->id]);
    $foreign = Medicine::factory()->create();

    foreach ([$inactive, $foreign] as $medicine) {
        $this->from(route('purchases.create'))->post(route('purchases.store'), purchasePayload($supplier->id, [[$medicine->id, 1, '10']], $branch->id))
            ->assertSessionHasErrors(['items' => PurchaseFieldRules::ITEMS_MESSAGE]);
    }

    expect(Purchase::count())->toBe(0);
});

test('a quantity above 4,294,967,295 has its own message and the largest quantity is accepted', function () {
    [$response] = tryPurchase([], [['MED', '4294967296', '0']]);
    $response->assertSessionHasErrors(['items' => PurchaseFieldRules::QUANTITY_TOO_LARGE_MESSAGE]);

    [$response] = tryPurchase([], [['MED', '4294967295', '0']]);
    $response->assertSessionHasNoErrors();
    expect(Purchase::firstOrFail()->items->first()->quantity_ordered)->toBe(4294967295);
});

test('there must be an item, and the rows cannot be a text, a nested array or a row that is not an array', function (mixed $items) {
    [$response] = tryPurchase(['items' => $items]);

    $response->assertRedirect(route('purchases.create'))->assertSessionHasErrors(['items' => PurchaseFieldRules::ITEMS_MESSAGE]);
    expect(Purchase::count())->toBe(0);
})->with([
    'none' => [[]],
    'a text' => ['abc'],
    'a row that is text' => [['abc']],
    'a row of arrays' => [[['medicine_id' => ['1'], 'quantity' => ['1'], 'unit_cost' => ['1']]]],
    'a row without keys' => [[[]]],
    'string keys' => [['a' => ['medicine_id' => '1', 'quantity' => '1', 'unit_cost' => '1']]],
]);

test('100 rows are accepted and 101 are refused with their own message', function () {
    [, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $medicines = Medicine::factory()->count(101)->create(['organization_id' => $organization->id]);
    $rows = fn (int $count) => $medicines->take($count)->map(fn (Medicine $medicine) => [$medicine->id, 1, '1'])->all();

    $this->from(route('purchases.create'))->post(route('purchases.store'), purchasePayload($supplier->id, $rows(101), $branch->id))
        ->assertSessionHasErrors(['items' => PurchaseFieldRules::TOO_MANY_MESSAGE]);
    expect(Purchase::count())->toBe(0);

    $this->post(route('purchases.store'), purchasePayload($supplier->id, $rows(100), $branch->id))->assertSessionHasNoErrors();
    expect(Purchase::firstOrFail()->items)->toHaveCount(100);
});

test('a request cut off before its last field is refused, never saved with rows missing', function () {
    [, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    $payload = purchasePayload($supplier->id, [[$medicine->id, 1, '10']], $branch->id);
    unset($payload['form_complete']);

    $this->from(route('purchases.create'))->post(route('purchases.store'), $payload)
        ->assertSessionHasErrors(['items' => PurchaseFieldRules::CUT_OFF_MESSAGE]);

    expect(Purchase::count())->toBe(0);
});

test('hand-made requests with odd shapes never cause a server error', function (array $overrides) {
    [$response] = tryPurchase($overrides);

    expect($response->getStatusCode())->toBeLessThan(500);
    $this->get(route('purchases.create'))->assertOk();
})->with([
    'every field an array' => [['supplier_id' => [['a']], 'purchase_date' => [[]], 'notes' => [[]], 'items' => [[['x' => ['y']]]], 'form_token' => [[]], 'form_branch_id' => [[]]]],
    'huge numbers' => [['items' => [['medicine_id' => str_repeat('9', 40), 'quantity' => str_repeat('9', 40), 'unit_cost' => str_repeat('9', 40)]]]],
    'null bytes' => [['supplier_invoice_number' => "a\0b", 'notes' => "x\0y", 'items' => [['medicine_id' => "1\0", 'quantity' => "1\0", 'unit_cost' => "1\0"]]]],
    'unicode digits' => [['items' => [['medicine_id' => '１２', 'quantity' => '٣', 'unit_cost' => '１']]]],
    'the items key is an integer' => [['items' => 5]],
]);
