<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A System Settings save was refused (L19, plan D28): the organization's settings row is missing, or the logo file could
 * not be written. Shown as an error toast on the settings page; nothing was saved.
 */
class SystemSettingRuleViolation extends RuntimeException {}
