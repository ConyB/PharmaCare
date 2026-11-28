<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A branch business rule refused the change (for example "the main branch cannot be deactivated").
 * `field` is the form field the message is shown under; the controller turns it into an
 * inline error (add / edit) or a warning toast (activate / deactivate).
 */
class BranchRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'status')
    {
        parent::__construct($message);
    }
}
