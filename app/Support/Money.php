<?php

namespace App\Support;

/**
 * Money is written in one place. Amounts are DECIMAL(15,2) strings ("25000.50"); nothing here converts to a float,
 * so no cent can be lost. UGX is shown without cents when there are none: "UGX 25,000", "UGX 25,000.50".
 */
class Money
{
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
     * @return array{0: string, 1: string} the whole part without leading zeros and the two cent digits
     */
    private static function split(string|int $amount): array
    {
        [$whole, $cents] = array_pad(explode('.', (string) $amount, 2), 2, '');

        return [ltrim($whole, '0') ?: '0', str_pad(substr($cents, 0, 2), 2, '0')];
    }
}
