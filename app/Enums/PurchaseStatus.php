<?php

namespace App\Enums;

/**
 * The approved purchase states (DATABASE_DESIGN.md section 29). L9 creates Drafts and cancels them; L10 receives them.
 * Only a Draft can be edited or cancelled.
 */
enum PurchaseStatus: string
{
    case Draft = 'Draft';
    case Received = 'Received';
    case Cancelled = 'Cancelled';

    /** The frozen badge colour: Received green, Cancelled red, Draft blue. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Received => 'success',
            self::Cancelled => 'danger',
            self::Draft => 'info',
        };
    }
}
