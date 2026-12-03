<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A prescription rule refused the save or the status change; nothing was written. `field` says where the form shows the
 * message (`items` is the line under the items, `form` the top of the form); `cells` marks bad item cells
 * (`items.N.medicine_id` => message). `toast` means the form cannot usefully be shown again: the controller answers with
 * a toast on the prescription instead (for example "This prescription is no longer eligible for editing.").
 */
class PrescriptionRuleViolation extends RuntimeException
{
    /**
     * @param  array<string, string>  $cells
     */
    public function __construct(
        string $message,
        public readonly ?string $field = null,
        public readonly array $cells = [],
        public readonly bool $toast = false,
    ) {
        parent::__construct($message);
    }
}
