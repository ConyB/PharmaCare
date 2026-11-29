<?php

use App\Support\Money;

test('ugx writes whole amounts without cents and keeps real cents', function (string|int $amount, string $expected) {
    expect(Money::ugx($amount))->toBe($expected);
})->with([
    ['25000.00', 'UGX 25,000'],
    ['25000.50', 'UGX 25,000.50'],
    ['25000.05', 'UGX 25,000.05'],
    ['0.00', 'UGX 0'],
    [999, 'UGX 999'],
    ['1234567.00', 'UGX 1,234,567'],
    ['9999999999999.99', 'UGX 9,999,999,999,999.99'],
]);

test('plain gives the form value: 25000.00 becomes 25000 and real cents stay', function (string|int $amount, string $expected) {
    expect(Money::plain($amount))->toBe($expected);
})->with([
    ['25000.00', '25000'],
    ['25000.50', '25000.50'],
    ['25000.10', '25000.10'],
    ['0.00', '0'],
    ['9999999999999.99', '9999999999999.99'],
]);
