<?php

namespace App\Enums;

/**
 * The stock movement types (DATABASE_DESIGN.md section 20). Only PURCHASE_RECEIPT exists now (L10 receiving). Each later
 * workflow adds its own case when it is built (L11 ADJUSTMENT_IN / ADJUSTMENT_OUT / EXPIRED / DAMAGED, L12 SALE), so this
 * list never suggests a workflow that does not exist yet. RETURN_IN and RETURN_OUT are deferred with returns.
 */
enum MovementType: string
{
    case PurchaseReceipt = 'PURCHASE_RECEIPT';
}
