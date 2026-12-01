<?php

namespace App\Enums;

/**
 * The stock status of a medicine in a branch (DATABASE_DESIGN.md section 30), derived every time from its saleable stock
 * and its reorder level, never stored. The SQL that decides it lives in App\Support\CurrentStock (one place).
 *
 *   saleable = 0                     Out of Stock
 *   0 < saleable <= reorder_level    Low Stock
 *   saleable > reorder_level         In Stock
 */
enum StockStatus: string
{
    case InStock = 'In Stock';
    case LowStock = 'Low Stock';
    case OutOfStock = 'Out of Stock';

    /** The frozen badge colours (stock.js and medicines.js). */
    public function badgeClass(): string
    {
        return match ($this) {
            self::InStock => 'success',
            self::LowStock => 'warning',
            self::OutOfStock => 'danger',
        };
    }
}
