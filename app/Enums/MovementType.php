<?php

namespace App\Enums;

/**
 * The stock movement types (DATABASE_DESIGN.md section 20). Only PURCHASE_RECEIPT exists now (L10 receiving). Each later
 * workflow adds its own case when it is built (L11B ADJUSTMENT_IN / ADJUSTMENT_OUT / EXPIRED / DAMAGED, L12 SALE), with its
 * frozen label and badge below, so this list never suggests a workflow that does not exist yet. RETURN_IN and RETURN_OUT
 * are deferred with returns.
 */
enum MovementType: string
{
    case PurchaseReceipt = 'PURCHASE_RECEIPT';

    /** The frozen stock-movements.js typeLabel(). */
    public function label(): string
    {
        return match ($this) {
            self::PurchaseReceipt => 'Purchase Receipt',
        };
    }

    /** The frozen typeBadge(): adjustments warning, a sale info, everything else neutral. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::PurchaseReceipt => 'neutral',
        };
    }
}
