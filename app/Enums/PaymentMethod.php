<?php

namespace App\Enums;

/**
 * The MVP payment methods (plan D20 decision 6, the frozen POS select): Cash and Mobile Money. No card, credit or split
 * payment. With Mobile Money the amount paid is always the total and the change 0, whatever the browser posts.
 */
enum PaymentMethod: string
{
    case Cash = 'Cash';
    case MobileMoney = 'Mobile Money';
}
