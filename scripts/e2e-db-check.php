<?php

/*
 * Used by scripts/e2e-branches.ps1 before it migrates anything.
 * Boots the application with the environment the script set and asks the DATABASE SERVER what it is
 * connected to (not what the configuration says). Prints one line and exits 0 only when it is
 * MySQL, database `pharmacare_test`, environment `testing`. Reads no secrets and writes nothing.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $row = DB::selectOne('select database() as db, version() as version, @@port as port');
} catch (Throwable $error) {
    fwrite(STDERR, 'Cannot reach the database: '.get_class($error)."\n");
    exit(1);
}

$environment = $app->environment();
echo "environment={$environment} database={$row->db} server=\"{$row->version}\" port={$row->port}\n";

$ok = $row->db === 'pharmacare_test'
    && $environment === 'testing'
    && ! str_contains(strtolower($row->version), 'mariadb');

exit($ok ? 0 : 2);
