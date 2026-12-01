<?php

namespace App\Enums;

use Carbon\CarbonInterface;

/**
 * The expiry status of a batch (DATABASE_DESIGN.md section 30), derived every time and never stored:
 *
 *   expiry_date <  today                         Expired
 *   today <= expiry_date <= today + warning days Expiring Soon
 *   expiry_date >  today + warning days          Safe
 *
 * `today` is the date in the application timezone (Africa/Kampala). A batch expiring today is Expiring Soon, still
 * saleable that day. The status looks at the date only: a depleted batch still has an expiry status.
 */
enum ExpiryStatus: string
{
    case Expired = 'Expired';
    case ExpiringSoon = 'Expiring Soon';
    case Safe = 'Safe';

    public static function of(CarbonInterface $expiryDate, CarbonInterface $today, int $warningDays): self
    {
        $expiry = $expiryDate->toDateString();

        return match (true) {
            $expiry < $today->toDateString() => self::Expired,
            $expiry <= $today->copy()->addDays($warningDays)->toDateString() => self::ExpiringSoon,
            default => self::Safe,
        };
    }

    /** The frozen badge colours: Safe is the prototype's "In Stock" green. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Expired => 'danger',
            self::ExpiringSoon => 'warning',
            self::Safe => 'success',
        };
    }
}
