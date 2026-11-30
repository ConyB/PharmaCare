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

test('toCents and fromCents convert exactly, without a float', function (string $amount, int $cents, string $text) {
    expect(Money::toCents($amount))->toBe($cents)
        ->and(Money::fromCents($cents))->toBe($text);
})->with([
    ['0', 0, '0.00'],
    ['0.05', 5, '0.05'],
    ['12.5', 1250, '12.50'],
    ['25000', 2500000, '25000.00'],
    ['25000.50', 2500050, '25000.50'],
    ['0.10', 10, '0.10'],
    ['9999999999999.99', Money::MAX_CENTS, '9999999999999.99'],
]);

test('toCents refuses anything that is not a plain amount with at most two decimals', function (string $amount) {
    expect(fn () => Money::toCents($amount))->toThrow(InvalidArgumentException::class);
})->with(['', '-1', '1e3', '1.234', '.5', '1.', ' 5', '5 ', '10000000000000', '1,000', 'abc', '0x10']);

test('fromCents refuses a negative amount or one too large for DECIMAL(15,2)', function (int $cents) {
    expect(fn () => Money::fromCents($cents))->toThrow(InvalidArgumentException::class);
})->with([-1, Money::MAX_CENTS + 1]);
