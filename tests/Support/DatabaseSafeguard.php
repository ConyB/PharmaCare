<?php

namespace Tests\Support;

use RuntimeException;

/**
 * Stops the test suite from running against any database other than pharmacare_test.
 *
 * The checks are plain string comparisons so they can be unit tested without a database.
 */
class DatabaseSafeguard
{
    public const REQUIRED_CONNECTION = 'mysql';

    public const REQUIRED_DATABASE = 'pharmacare_test';

    /**
     * Check the configuration. Call this before opening any connection.
     */
    public static function assertConfiguredForTests(string $connection, ?string $database): void
    {
        if ($connection !== self::REQUIRED_CONNECTION) {
            self::abort("the default connection is \"{$connection}\"");
        }

        if ($database !== self::REQUIRED_DATABASE) {
            self::abort('the configured database is "'.($database ?? 'none').'"');
        }
    }

    /**
     * Check the database the server says we are really connected to.
     * This still catches the case where cached configuration ignored phpunit.xml.
     */
    public static function assertConnectedTo(?string $database): void
    {
        if ($database !== self::REQUIRED_DATABASE) {
            self::abort('the server reports the connected database is "'.($database ?? 'none').'"');
        }
    }

    private static function abort(string $reason): never
    {
        throw new RuntimeException(
            'Tests aborted to protect your data: '.$reason.'. '
            .'Tests may only run on the "'.self::REQUIRED_CONNECTION.'" connection '
            .'with the "'.self::REQUIRED_DATABASE.'" database. '
            .'If configuration is cached, run "php artisan config:clear".'
        );
    }
}
