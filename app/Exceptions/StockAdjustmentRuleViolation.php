<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A stock adjustment rule refused the save (for example "Batch B has only 3 units remaining."). With a `field`, the
 * controller shows the message under that field of the modal; without one (`form`), at the top of the modal.
 */
class StockAdjustmentRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
