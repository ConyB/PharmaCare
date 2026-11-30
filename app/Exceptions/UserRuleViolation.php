<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A user business rule refused the change (for example "at least one active Administrator must remain").
 * With a `field`, the controller shows the message under that form field (Add / Edit). Without one it is a
 * guard, shown as a warning toast, as the frozen screen does (plan decisions D10 and D15).
 */
class UserRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
