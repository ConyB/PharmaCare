<?php

namespace App\Enums;

/**
 * The fixed reasons for cancelling a sale (L12B, plan D21 decision 3), in the order the Cancel Sale modal lists them. The
 * reason is stored in its own column, sales.cancellation_reason (the database CHECK lists the same values), never as a
 * prefix in sales.notes. A note is required for Other (SaleCancellationFieldRules).
 */
enum SaleCancellationReason: string
{
    case WrongItemOrQuantity = 'Wrong item or quantity';
    case DuplicateSale = 'Duplicate sale';
    case PaymentNotReceived = 'Payment not received';
    case Other = 'Other';
}
