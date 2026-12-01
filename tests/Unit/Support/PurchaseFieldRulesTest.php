<?php

use App\Exceptions\PurchaseRuleViolation;
use App\Support\Money;
use App\Support\PurchaseFieldRules;

test('line totals and the total are exact to the cent', function () {
    $result = PurchaseFieldRules::calculate([
        ['medicine_id' => 1, 'quantity' => 3, 'unit_cost' => '1500.50'],
        ['medicine_id' => 2, 'quantity' => 1, 'unit_cost' => '0.05'],
        ['medicine_id' => 3, 'quantity' => 7, 'unit_cost' => '0.10'],
        ['medicine_id' => 4, 'quantity' => 10, 'unit_cost' => '0'],
    ]);

    expect(array_column($result['lines'], 'line_total'))->toBe(['4501.50', '0.05', '0.70', '0.00'])
        ->and($result['total'])->toBe('4502.25');
});

test('amounts that a float would get wrong stay exact', function () {
    // As floats 1.15 * 100 is 114.99999999999999 and 0.57 * 100 is 56.99999999999999.
    $result = PurchaseFieldRules::calculate([
        ['medicine_id' => 1, 'quantity' => 100, 'unit_cost' => '1.15'],
        ['medicine_id' => 2, 'quantity' => 100, 'unit_cost' => '0.57'],
        ['medicine_id' => 3, 'quantity' => 3, 'unit_cost' => '0.10'],
    ]);

    expect(array_column($result['lines'], 'line_total'))->toBe(['115.00', '57.00', '0.30'])
        ->and($result['total'])->toBe('172.30');
});

test('the largest amount that fits is accepted and one cent more is refused', function () {
    $largest = PurchaseFieldRules::calculate([['medicine_id' => 1, 'quantity' => 1, 'unit_cost' => '9999999999999.99']]);
    expect($largest['total'])->toBe('9999999999999.99');

    expect(fn () => PurchaseFieldRules::calculate([['medicine_id' => 1, 'quantity' => 2, 'unit_cost' => '5000000000000.00']]))->toThrow(PurchaseRuleViolation::class)
        ->and(fn () => PurchaseFieldRules::calculate([
            ['medicine_id' => 1, 'quantity' => 1, 'unit_cost' => '9999999999999.99'],
            ['medicine_id' => 2, 'quantity' => 1, 'unit_cost' => '0.01'],
        ]))->toThrow(PurchaseRuleViolation::class);
});

test('the largest quantity times a cost of one cent does not overflow', function () {
    $result = PurchaseFieldRules::calculate([['medicine_id' => 1, 'quantity' => PurchaseFieldRules::MAX_QUANTITY, 'unit_cost' => '0.01']]);

    expect($result['total'])->toBe('42949672.95');
});

test('the largest quantity times the largest cost is refused before any multiplication can overflow', function () {
    expect(fn () => PurchaseFieldRules::calculate([['medicine_id' => 1, 'quantity' => PurchaseFieldRules::MAX_QUANTITY, 'unit_cost' => '9999999999999.99']]))
        ->toThrow(PurchaseRuleViolation::class, PurchaseFieldRules::TOTAL_TOO_LARGE_MESSAGE);
});

test('a free item (cost 0) costs nothing however many are ordered', function () {
    expect(PurchaseFieldRules::calculate([['medicine_id' => 1, 'quantity' => PurchaseFieldRules::MAX_QUANTITY, 'unit_cost' => '0']])['total'])->toBe('0.00');
});

test('the total of 100 lines at the largest allowed line total is refused, not overflowed', function () {
    $lines = array_map(fn (int $id): array => ['medicine_id' => $id, 'quantity' => 1, 'unit_cost' => '9999999999999.99'], range(1, 100));

    expect(fn () => PurchaseFieldRules::calculate($lines))->toThrow(PurchaseRuleViolation::class);
});

test('lines turns validated rows into integers and a two-decimal cost', function () {
    expect(PurchaseFieldRules::lines([['medicine_id' => '007', 'quantity' => '0005', 'unit_cost' => '12.5']]))
        ->toBe([['medicine_id' => 7, 'quantity' => 5, 'unit_cost' => '12.50']]);
});

test('clean makes a plain list of rows, drops extra keys and never lets a non-array row through', function () {
    $clean = PurchaseFieldRules::clean([
        'supplier_id' => ' 5 ',
        'supplier_invoice_number' => "  INV \t 1 ",
        'notes' => "  a\r\nb  ",
        'items' => ['x' => ['medicine_id' => ' 1 ', 'quantity' => '2', 'unit_cost' => '3', 'status' => 'hack'], 'y' => 'text', 'z' => ['medicine_id' => ['a']]],
    ]);

    expect($clean['supplier_id'])->toBe('5')
        ->and($clean['supplier_invoice_number'])->toBe('INV 1')
        ->and($clean['notes'])->toBe("a\nb")
        ->and($clean['items'])->toBe([
            ['medicine_id' => '1', 'quantity' => '2', 'unit_cost' => '3'],
            null,
            ['medicine_id' => ['a'], 'quantity' => null, 'unit_cost' => null],
        ]);
});

test('clean looks at one row more than the limit and no further', function () {
    $rows = array_fill(0, 5000, ['medicine_id' => '1', 'quantity' => '1', 'unit_cost' => '1']);

    expect(PurchaseFieldRules::clean(['items' => $rows])['items'])->toHaveCount(PurchaseFieldRules::MAX_ITEMS + 1);
});

test('empty optional fields become null', function () {
    $clean = PurchaseFieldRules::clean(['supplier_invoice_number' => '   ', 'notes' => " \n ", 'items' => []]);

    expect($clean['supplier_invoice_number'])->toBeNull()->and($clean['notes'])->toBeNull()->and($clean['items'])->toBe([])
        ->and(Money::MAX_CENTS)->toBe(999999999999999);
});
