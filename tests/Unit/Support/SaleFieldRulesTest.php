<?php

use App\Enums\PaymentMethod;
use App\Support\PurchaseFieldRules;
use App\Support\SaleFieldRules;

/**
 * A valid POS checkout body, before clean(). $overrides replace whole keys.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function checkoutInput(array $overrides = []): array
{
    return [
        'items' => [['medicine_id' => '7', 'quantity' => '2'], ['medicine_id' => '3', 'quantity' => '1']],
        'customer_id' => '',
        'payment_method' => 'Cash',
        'amount_paid' => '5000',
        'shown_total_cents' => '450000',
        'form_complete' => '1',
        ...$overrides,
    ];
}

/** The one message check() gives for this input, or null when it passes. */
function checkoutError(array $input): ?string
{
    return SaleFieldRules::check(SaleFieldRules::clean($input))['error'];
}

test('a valid body gives the lines in cart order, the customer, the payment and exact cents', function () {
    $checked = SaleFieldRules::check(SaleFieldRules::clean(checkoutInput(['customer_id' => '12', 'amount_paid' => ' 5000.5 '])));

    expect($checked['error'])->toBeNull()
        ->and($checked['values'])->toBe([
            'lines' => [['medicine_id' => 7, 'quantity' => 2], ['medicine_id' => 3, 'quantity' => 1]],
            'customer_id' => 12,
            'payment_method' => PaymentMethod::Cash,
            'amount_paid_cents' => 500050,
            'shown_total_cents' => 450000,
        ]);
});

test('walk-in is no customer, and Mobile Money does not read the amount at all', function () {
    $checked = SaleFieldRules::check(SaleFieldRules::clean(checkoutInput(['payment_method' => 'Mobile Money', 'amount_paid' => ['not', 'text']])));

    expect($checked['values']['customer_id'])->toBeNull()
        ->and($checked['values']['payment_method'])->toBe(PaymentMethod::MobileMoney)
        ->and($checked['values']['amount_paid_cents'])->toBeNull();
});

test('a malformed body gets its message and never an error', function (array $overrides, string $message) {
    expect(checkoutError(checkoutInput($overrides)))->toBe($message);
})->with([
    'cut off (no form_complete)' => [['form_complete' => null], PurchaseFieldRules::CUT_OFF_MESSAGE],
    'form_complete as an array' => [['form_complete' => ['1']], PurchaseFieldRules::CUT_OFF_MESSAGE],
    'no items' => [['items' => null], SaleFieldRules::EMPTY_CART_MESSAGE],
    'items as text' => [['items' => 'x'], SaleFieldRules::EMPTY_CART_MESSAGE],
    'an empty cart' => [['items' => []], SaleFieldRules::EMPTY_CART_MESSAGE],
    '51 lines' => [['items' => array_map(fn (int $id): array => ['medicine_id' => (string) $id, 'quantity' => '1'], range(1, 51))], SaleFieldRules::TOO_MANY_MESSAGE],
    'a line that is not an array' => [['items' => ['7']], SaleFieldRules::ITEM_MESSAGE],
    'a missing medicine' => [['items' => [['quantity' => '1']]], SaleFieldRules::ITEM_MESSAGE],
    'a medicine id that is text' => [['items' => [['medicine_id' => 'abc', 'quantity' => '1']]], SaleFieldRules::ITEM_MESSAGE],
    'medicine id 0' => [['items' => [['medicine_id' => '0', 'quantity' => '1']]], SaleFieldRules::ITEM_MESSAGE],
    'a nested medicine id' => [['items' => [['medicine_id' => ['7'], 'quantity' => '1']]], SaleFieldRules::ITEM_MESSAGE],
    'a medicine id beyond 18 digits' => [['items' => [['medicine_id' => '1234567890123456789', 'quantity' => '1']]], SaleFieldRules::ITEM_MESSAGE],
    'quantity 0' => [['items' => [['medicine_id' => '7', 'quantity' => '0']]], SaleFieldRules::ITEM_MESSAGE],
    'a negative quantity' => [['items' => [['medicine_id' => '7', 'quantity' => '-1']]], SaleFieldRules::ITEM_MESSAGE],
    'a decimal quantity' => [['items' => [['medicine_id' => '7', 'quantity' => '1.5']]], SaleFieldRules::ITEM_MESSAGE],
    'exponent notation' => [['items' => [['medicine_id' => '7', 'quantity' => '1e3']]], SaleFieldRules::ITEM_MESSAGE],
    'a plus sign' => [['items' => [['medicine_id' => '7', 'quantity' => '+3']]], SaleFieldRules::ITEM_MESSAGE],
    'a huge quantity' => [['items' => [['medicine_id' => '7', 'quantity' => '99999999999999999999']]], SaleFieldRules::ITEM_MESSAGE],
    'invalid UTF-8 in a quantity' => [['items' => [['medicine_id' => '7', 'quantity' => "\xff3"]]], SaleFieldRules::ITEM_MESSAGE],
    'quantity 10,001' => [['items' => [['medicine_id' => '7', 'quantity' => '10001']]], SaleFieldRules::QUANTITY_TOO_LARGE_MESSAGE],
    'the same medicine twice' => [['items' => [['medicine_id' => '7', 'quantity' => '1'], ['medicine_id' => '07', 'quantity' => '2']]], SaleFieldRules::DUPLICATE_MESSAGE],
    'a customer id that is text' => [['customer_id' => 'abc'], SaleFieldRules::CUSTOMER_MESSAGE],
    'a nested customer id' => [['customer_id' => ['1']], SaleFieldRules::CUSTOMER_MESSAGE],
    'an unknown payment method' => [['payment_method' => 'Card'], SaleFieldRules::PAYMENT_MESSAGE],
    'a nested payment method' => [['payment_method' => ['Cash']], SaleFieldRules::PAYMENT_MESSAGE],
    'no cash amount' => [['amount_paid' => ''], SaleFieldRules::AMOUNT_MESSAGE],
    'a negative cash amount' => [['amount_paid' => '-5'], SaleFieldRules::AMOUNT_MESSAGE],
    'three decimals' => [['amount_paid' => '1.234'], SaleFieldRules::AMOUNT_MESSAGE],
    'a cash amount in exponent notation' => [['amount_paid' => '1e5'], SaleFieldRules::AMOUNT_MESSAGE],
    'a cash amount beyond DECIMAL(15,2)' => [['amount_paid' => '12345678901234'], SaleFieldRules::AMOUNT_MESSAGE],
    'no shown total' => [['shown_total_cents' => null], SaleFieldRules::INCOMPLETE_MESSAGE],
    'a shown total that is text' => [['shown_total_cents' => '45.00'], SaleFieldRules::INCOMPLETE_MESSAGE],
]);

test('50 lines and 10,000 units per line are still allowed', function () {
    $lines = array_map(fn (int $id): array => ['medicine_id' => (string) $id, 'quantity' => '10000'], range(1, 50));

    expect(checkoutError(checkoutInput(['items' => $lines])))->toBeNull();
});

test('clean() keeps only the first 51 lines, so a huge cart costs nothing', function () {
    $lines = array_fill(0, 5000, ['medicine_id' => '1', 'quantity' => '1']);

    expect(SaleFieldRules::clean(['items' => $lines])['items'])->toHaveCount(51);
});

test('cash must cover the total and may exceed it by at most UGX 1,000,000', function (int $paid, ?string $message) {
    expect(SaleFieldRules::cashProblem($paid, 200000))->toBe($message);
})->with([
    'exactly the total' => [200000, null],
    'one cent short' => [199999, SaleFieldRules::CASH_SHORT_MESSAGE],
    'UGX 1,000,000 above' => [100200000, null],
    'one cent more than that' => [100200001, SaleFieldRules::CASH_TOO_MUCH_MESSAGE],
]);
