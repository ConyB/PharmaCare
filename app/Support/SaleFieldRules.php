<?php

namespace App\Support;

use App\Enums\PaymentMethod;
use App\Models\Medicine;

/**
 * The rules and messages of the Point of Sale checkout (L12, plan D20), written once. clean() and check() look only at
 * the posted values (no database): the Form Request uses them to refuse a malformed request early, and
 * SaleCheckoutService runs check() AGAIN before it locks anything, so what it saves always passed these rules. Every
 * rule that needs the database (medicine and customer status, prices, stock, cash) is checked by the service on the
 * rows it has locked, with the messages below.
 *
 * What the browser may send: the lines (medicine id and whole quantity only), the customer, the payment method, the
 * amount paid (Cash only) and the total the page showed (only COMPARED with the server's total, never used). It can never
 * set the organization, branch, user, price, line totals, total, change, batch, status, references or dates.
 *
 * Nothing in a request can cause a server error: every value is checked for its shape before it is used, invalid UTF-8
 * is replaced (mb_scrub), and money is exact integer cents (App\Support\Money), never a float.
 */
class SaleFieldRules
{
    /** At most 50 lines (plan D20): 2 fields per line, far below PHP's max_input_vars of 1000. */
    public const MAX_ITEMS = 50;

    /** At most 10,000 units on one line (plan D20); the saleable stock is the real limit. */
    public const MAX_QUANTITY = 10000;

    /** Cash may exceed the total by at most UGX 1,000,000 (plan D20), in cents. */
    public const MAX_CASH_ABOVE_TOTAL_CENTS = 100000000;

    public const SUCCESS_MESSAGE = 'Sale completed and receipt generated.';

    public const ALREADY_COMPLETED_MESSAGE = 'This sale was already completed.';

    public const IN_PROGRESS_MESSAGE = 'This sale is already being completed. Wait a moment, then check Sales History before trying again.';

    /** The frozen app.js warning toast. The cart is not refilled: it belonged to the other branch's stock. */
    public const BRANCH_CHANGED_MESSAGE = 'The uncommitted sale was cleared when the branch changed.';

    public const BRANCH_INACTIVE_MESSAGE = 'The branch is no longer active. Switch to an active branch and try again.';

    public const EMPTY_CART_MESSAGE = 'Your cart is empty.';

    public const TOO_MANY_MESSAGE = 'A sale can have at most 50 items.';

    public const ITEM_MESSAGE = 'Every item needs a valid medicine and a whole quantity of at least 1.';

    public const QUANTITY_TOO_LARGE_MESSAGE = 'Quantity is too large. A sale line can have at most 10,000 units.';

    public const DUPLICATE_MESSAGE = 'Each medicine can appear only once in a sale.';

    public const CUSTOMER_MESSAGE = 'The selected customer is no longer active. Choose an active customer or use Walk-in Customer.';

    public const PAYMENT_MESSAGE = 'Choose a payment method.';

    public const AMOUNT_MESSAGE = 'Enter a valid amount paid in UGX (at most two decimals).';

    public const CASH_SHORT_MESSAGE = 'Cash received must cover the total.';

    public const CASH_TOO_MUCH_MESSAGE = 'Amount paid cannot be more than UGX 1,000,000 above the total. Check the amount.';

    public const INCOMPLETE_MESSAGE = 'The sale form is incomplete. Reload the Point of Sale and try again.';

    public const MEDICINE_GONE_MESSAGE = 'A medicine in the cart is no longer available. Remove it and try again.';

    public const TOTAL_TOO_LARGE_MESSAGE = 'The sale total is too large.';

    public const NUMBER_MESSAGE = 'The sale could not be numbered. Nothing was saved. Please try again.';

    public static function inactiveMedicineMessage(Medicine $medicine): string
    {
        return self::label($medicine).' is inactive and can no longer be sold. Remove it from the cart.';
    }

    /** A line priced 0 is refused (plan D20): stock would leave as a "sale" with no money and no reason recorded. */
    public static function noPriceMessage(Medicine $medicine): string
    {
        return self::label($medicine).' has no selling price and cannot be sold. Ask an Administrator or Pharmacist to set its price.';
    }

    /** The frozen "Only N saleable units are currently available.", naming the medicine (a cart has several lines). */
    public static function shortStockMessage(Medicine $medicine, int $available): string
    {
        return 'Only '.$available.' saleable units of '.self::label($medicine).' are currently available.';
    }

    /**
     * A price changed after the page was loaded: nothing is sold, and the cashier sees the new total. The dispensing page
     * (L14) names itself: it reloads with the new prices.
     */
    public static function priceChangedMessage(int $totalCents, bool $dispensing = false): string
    {
        $total = Money::ugx(Money::fromCents($totalCents));

        return $dispensing
            ? 'Prices changed after the dispensing page was opened. The new total is '.$total.'. Check the total and complete the sale again.'
            : 'Prices changed after the Point of Sale was opened. The new total is '.$total.'. Check the cart and complete the sale again.';
    }

    /** "Paracetamol 500mg": the name with the strength, so two strengths of one medicine are told apart. */
    public static function label(Medicine $medicine): string
    {
        return trim($medicine->name.' '.$medicine->strength);
    }

    /**
     * Cleans the posted values the same way every time (safe to run twice). Anything that is not text is left as it is,
     * for check() to refuse. Only the first MAX_ITEMS + 1 lines are kept, so a huge request costs nothing.
     *
     * @param  array<string, mixed>  $input
     * @return array{items: mixed, customer_id: mixed, payment_method: mixed, amount_paid: mixed, shown_total_cents: mixed, form_complete: mixed}
     */
    public static function clean(array $input): array
    {
        $items = $input['items'] ?? null;

        if (is_array($items)) {
            $items = array_map(
                fn (mixed $row): mixed => is_array($row)
                    ? ['medicine_id' => self::line($row['medicine_id'] ?? null), 'quantity' => self::line($row['quantity'] ?? null)]
                    : $row,
                array_slice(array_values($items), 0, self::MAX_ITEMS + 1),
            );
        }

        return [
            'items' => $items,
            'customer_id' => self::line($input['customer_id'] ?? null),
            'payment_method' => self::line($input['payment_method'] ?? null),
            'amount_paid' => self::line($input['amount_paid'] ?? null),
            'shown_total_cents' => self::line($input['shown_total_cents'] ?? null),
            'form_complete' => self::line($input['form_complete'] ?? null),
        ];
    }

    /**
     * The checked values, or the one message to show (the POS shows one message in #posError). The lines keep the order
     * they were added to the cart in; the service locks them in medicine id order.
     *
     * @param  array<string, mixed>  $clean  the output of clean()
     * @return array{error: ?string, values: array{lines: list<array{medicine_id: int, quantity: int}>, customer_id: ?int, payment_method: PaymentMethod, amount_paid_cents: ?int, shown_total_cents: int}|null}
     */
    public static function check(array $clean): array
    {
        // The form's last field: without it PHP cut the request short (max_input_vars or post_max_size).
        if ($clean['form_complete'] !== '1') {
            return self::refuse(PurchaseFieldRules::CUT_OFF_MESSAGE);
        }

        $items = $clean['items'];

        if (! is_array($items) || $items === []) {
            return self::refuse(self::EMPTY_CART_MESSAGE);
        }

        if (count($items) > self::MAX_ITEMS) {
            return self::refuse(self::TOO_MANY_MESSAGE);
        }

        $lines = [];

        foreach ($items as $row) {
            if (! is_array($row) || ! self::isId($row['medicine_id']) || ! is_string($row['quantity']) || preg_match('/^[0-9]{1,10}$/', $row['quantity']) !== 1 || (int) $row['quantity'] < 1) {
                return self::refuse(self::ITEM_MESSAGE);
            }

            if ((int) $row['quantity'] > self::MAX_QUANTITY) {
                return self::refuse(self::QUANTITY_TOO_LARGE_MESSAGE);
            }

            $lines[] = ['medicine_id' => (int) $row['medicine_id'], 'quantity' => (int) $row['quantity']];
        }

        // The POS adds to the existing line, so only a hand-made request repeats a medicine (refused, plan D20).
        if (count(array_unique(array_column($lines, 'medicine_id'))) !== count($lines)) {
            return self::refuse(self::DUPLICATE_MESSAGE);
        }

        $customer = $clean['customer_id'];

        if ($customer !== null && $customer !== '' && ! self::isId($customer)) {
            return self::refuse(self::CUSTOMER_MESSAGE);
        }

        $payment = is_string($clean['payment_method']) ? PaymentMethod::tryFrom($clean['payment_method']) : null;

        if ($payment === null) {
            return self::refuse(self::PAYMENT_MESSAGE);
        }

        // Mobile Money: the amount paid is the total, so whatever was posted is not even read.
        $paid = null;

        if ($payment === PaymentMethod::Cash) {
            if (! is_string($clean['amount_paid']) || preg_match('/^[0-9]{1,13}(\.[0-9]{1,2})?$/', $clean['amount_paid']) !== 1) {
                return self::refuse(self::AMOUNT_MESSAGE);
            }

            $paid = Money::toCents($clean['amount_paid']);
        }

        $shown = $clean['shown_total_cents'];

        if (! is_string($shown) || preg_match('/^[0-9]{1,15}$/', $shown) !== 1) {
            return self::refuse(self::INCOMPLETE_MESSAGE);
        }

        return ['error' => null, 'values' => [
            'lines' => $lines,
            'customer_id' => $customer === null || $customer === '' ? null : (int) $customer,
            'payment_method' => $payment,
            'amount_paid_cents' => $paid,
            'shown_total_cents' => (int) $shown,
        ]];
    }

    /** The Cash rule on the total the server worked out: at least the total, at most UGX 1,000,000 above it. */
    public static function cashProblem(int $paidCents, int $totalCents): ?string
    {
        if ($paidCents < $totalCents) {
            return self::CASH_SHORT_MESSAGE;
        }

        return $paidCents - $totalCents > self::MAX_CASH_ABOVE_TOTAL_CENTS ? self::CASH_TOO_MUCH_MESSAGE : null;
    }

    private static function isId(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9]{1,18}$/', $value) === 1 && (int) $value > 0;
    }

    private static function line(mixed $value): mixed
    {
        return is_string($value) ? Text::trim(mb_scrub($value, 'UTF-8')) : $value;
    }

    /** @return array{error: string, values: null} */
    private static function refuse(string $message): array
    {
        return ['error' => $message, 'values' => null];
    }
}
