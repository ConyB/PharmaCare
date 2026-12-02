<?php

namespace App\Enums;

/**
 * The approved sale states (DATABASE_DESIGN.md section 29). L12 writes only Completed; Cancelled exists for the frozen
 * badge and Status filter and is written by the L12B cancellation workflow. There is no Refunded state (refunds are
 * deferred).
 */
enum SaleStatus: string
{
    case Completed = 'Completed';
    case Cancelled = 'Cancelled';

    /** The frozen badge colour: Completed green, Cancelled red. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Completed => 'success',
            self::Cancelled => 'danger',
        };
    }
}
