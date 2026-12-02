<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A sale cancellation rule refused the cancellation; nothing was saved. With a `field` (reason, note), the controller
 * shows the message under that field of the Cancel Sale modal; without one, at the top of the modal. A `toast` refusal
 * ("already cancelled", "not today") is shown as a warning toast instead, because the page it returns to has no modal
 * any more (plan D21).
 */
class SaleCancellationRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null, public readonly bool $toast = false)
    {
        parent::__construct($message);
    }
}
