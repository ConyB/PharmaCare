<?php

namespace App\Enums;

/**
 * The direction of a stock movement (DATABASE_DESIGN.md section 20): the whole domain of the column. L10 writes only In.
 */
enum MovementDirection: string
{
    case In = 'IN';
    case Out = 'OUT';

    /** The Direction filter's option text (frozen). */
    public function label(): string
    {
        return match ($this) {
            self::In => 'Stock In',
            self::Out => 'Stock Out',
        };
    }

    /** The Stock Movement Report's Direction badge text (L17B, D26: "In" / "Out", not the frozen report's stock statuses). */
    public function shortLabel(): string
    {
        return match ($this) {
            self::In => 'In',
            self::Out => 'Out',
        };
    }

    /** The frozen directionBadge(): IN green, OUT red. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::In => 'success',
            self::Out => 'danger',
        };
    }

    /** The Lucide icon of the frozen directionBadge(). */
    public function icon(): string
    {
        return match ($this) {
            self::In => 'arrow-down-to-line',
            self::Out => 'arrow-up-from-line',
        };
    }
}
