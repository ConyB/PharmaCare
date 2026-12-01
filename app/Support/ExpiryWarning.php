<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\SystemSetting;

/**
 * The expiry warning period of an organization (system_settings.expiry_warning_days): a batch expiring within this many
 * days is "Expiring Soon" (DATABASE_DESIGN.md section 30). Every organization is created with its settings row; if that
 * row were ever missing, the approved default below is used, never a number typed somewhere else (as Brand does).
 */
class ExpiryWarning
{
    /** The approved default period, the one the setup seeder gives a new organization. */
    public const DEFAULT_DAYS = 30;

    public static function days(Organization|int $organization): int
    {
        $days = SystemSetting::forOrganization($organization)->value('expiry_warning_days');

        return $days === null ? self::DEFAULT_DAYS : (int) $days;
    }
}
