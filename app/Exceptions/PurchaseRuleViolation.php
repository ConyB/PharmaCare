<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A purchase business rule refused the save (for example "only a Draft can be edited"). With a `field`, the controller
 * shows the message under that form field (`items` is the message line under the item table); without one it is shown
 * at the top of the form, or as a toast when the page cannot be shown again.
 */
class PurchaseRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
