<?php

namespace App\Support;

/**
 * Money is written in one place. Amounts are DECIMAL(15,2) strings ("25000.50"); nothing here converts to a float,
 * so no cent can be lost. UGX is shown without cents when there are none: "UGX 25,000", "UGX 25,000.50".
 */
class Money
{
    /** The largest amount a DECIMAL(15,2) column holds, in cents: 9,999,999,999,999.99 UGX. */
    public const MAX_CENTS = 999999999999999;

    /** @param  string|int  $amount  a decimal string such as "25000.00", or a whole number */
    public static function ugx(string|int $amount): string
    {
        [$whole, $cents] = self::split($amount);

        return 'UGX '.preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole).($cents === '00' ? '' : '.'.$cents);
    }

    /**
     * The amount for a form field: "25000.00" becomes "25000", real cents are kept ("25000.50").
     */
    public static function plain(string|int $amount): string
    {
        [$whole, $cents] = self::split($amount);

        return $cents === '00' ? $whole : $whole.'.'.$cents;
    }

    /**
     * "25000.50" becomes 2500050 (cents). Only a validated amount is accepted: digits with at most two decimals and at
     * most 13 whole digits, so the result always fits a DECIMAL(15,2) column and a 64-bit integer. Purchase maths is done
     * in cents so no float is ever involved.
     *
     * @throws \InvalidArgumentException for anything else
     */
    public static function toCents(string $amount): int
    {
        if (! preg_match('/^[0-9]{1,13}(\.[0-9]{1,2})?$/', $amount)) {
            throw new \InvalidArgumentException('Not a valid money amount.');
        }

        [$whole, $cents] = self::split($amount);

        return (int) $whole * 100 + (int) $cents;
    }

    /** 2500050 becomes "25000.50" (the DECIMAL(15,2) text). */
    public static function fromCents(int $cents): string
    {
        if ($cents < 0 || $cents > self::MAX_CENTS) {
            throw new \InvalidArgumentException('Amount out of range.');
        }

        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * The average of $count amounts that add up to $total (a DECIMAL text such as a SUM(total_amount)), as a DECIMAL text
     * of WHOLE shillings: the Sales Report's Average Sale Value (L17B, plan D26). "0.00" when there is nothing to average.
     *
     * Whole shillings because the frozen report shows UGX without decimals (reports.js money(): maximumFractionDigits 0)
     * and UGX has no smaller coin. Rounded half up (1,000.50 becomes 1,001), with integer maths only:
     * round(cents / count / 100) half up = floor((cents + 50 x count) / (100 x count)), so no float ever touches money.
     */
    public static function averageToShilling(string $total, int $count): string
    {
        if ($count <= 0) {
            return '0.00';
        }

        return self::fromCents(intdiv(self::toCents($total) + 50 * $count, 100 * $count) * 100);
    }

    /**
     * @return array{0: string, 1: string} the whole part without leading zeros and the two cent digits
     */
    private static function split(string|int $amount): array
    {
        [$whole, $cents] = array_pad(explode('.', (string) $amount, 2), 2, '');

        return [ltrim($whole, '0') ?: '0', str_pad(substr($cents, 0, 2), 2, '0')];
    }
}
