<?php

namespace App\Enums;

/**
 * The Expiry Risk of a medicine in a branch (the frozen Current Stock risk()), derived from its batches WITH STOCK, never
 * stored. The SQL that decides it lives in App\Support\CurrentStock (one place).
 *
 *   no batch with stock                         No Stock
 *   a batch with stock has expired              Expired Stock Present
 *   a batch with stock expires within the warning period (today included)   Expiring Soon
 *   otherwise                                   Safe
 */
enum ExpiryRisk: string
{
    case NoStock = 'No Stock';
    case ExpiredStockPresent = 'Expired Stock Present';
    case ExpiringSoon = 'Expiring Soon';
    case Safe = 'Safe';

    /**
     * The values the Expiry State filter offers (frozen: "No Stock" is not offered; the Stock Status filter covers it).
     *
     * @return list<self>
     */
    public static function filterable(): array
    {
        return [self::Safe, self::ExpiringSoon, self::ExpiredStockPresent];
    }

    /** The frozen badge colours (stock.js badge()). */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Safe => 'success',
            self::ExpiringSoon => 'warning',
            self::NoStock => 'neutral',
            self::ExpiredStockPresent => 'danger',
        };
    }
}
