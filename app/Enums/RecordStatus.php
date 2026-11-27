<?php

namespace App\Enums;

/**
 * The Active / Inactive value stored in the `status` column of organizations,
 * branches and (in later phases) other records that are deactivated, not deleted.
 */
enum RecordStatus: string
{
    case Active = 'Active';
    case Inactive = 'Inactive';
}
