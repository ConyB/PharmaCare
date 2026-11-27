<?php

use Tests\Support\DatabaseSafeguard;

it('accepts the mysql connection with the pharmacare_test database', function () {
    DatabaseSafeguard::assertConfiguredForTests('mysql', 'pharmacare_test');
    DatabaseSafeguard::assertConnectedTo('pharmacare_test');

    expect(true)->toBeTrue();
});

it('rejects the development database in the configuration', function () {
    DatabaseSafeguard::assertConfiguredForTests('mysql', 'pharmacare');
})->throws(RuntimeException::class, 'configured database is "pharmacare"');

it('rejects a connection that is not mysql', function () {
    DatabaseSafeguard::assertConfiguredForTests('sqlite', 'pharmacare_test');
})->throws(RuntimeException::class, 'default connection is "sqlite"');

it('rejects a missing database name', function () {
    DatabaseSafeguard::assertConfiguredForTests('mysql', null);
})->throws(RuntimeException::class, 'configured database is "none"');

it('rejects a server that reports a different database', function () {
    DatabaseSafeguard::assertConnectedTo('pharmacare');
})->throws(RuntimeException::class, 'connected database is "pharmacare"');

it('rejects a server that reports no database', function () {
    DatabaseSafeguard::assertConnectedTo(null);
})->throws(RuntimeException::class, 'connected database is "none"');
