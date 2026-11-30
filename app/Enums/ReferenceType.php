<?php

namespace App\Enums;

/**
 * The kinds of reference number the server generates (DATABASE_DESIGN.md section 41): where each one is stored and its
 * prefix. Only Purchase exists now. L12-L14 add Sale, Receipt and Prescription as one case each, with the table and
 * column that hold the number; ReferenceNumberService needs no other change.
 */
enum ReferenceType: string
{
    case Purchase = 'PUR';

    public function prefix(): string
    {
        return $this->value;
    }

    public function table(): string
    {
        return match ($this) {
            self::Purchase => 'purchases',
        };
    }

    public function column(): string
    {
        return match ($this) {
            self::Purchase => 'purchase_reference',
        };
    }
}
