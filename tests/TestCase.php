<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Tests\Support\DatabaseSafeguard;

abstract class TestCase extends BaseTestCase
{
    /**
     * Laravel boots the application first and then calls this method to start
     * traits such as RefreshDatabase (which migrates and wipes the database).
     * The safeguard runs here, before parent::setUpTraits(), so it always
     * comes first.
     */
    protected function setUpTraits(): array
    {
        DatabaseSafeguard::assertConfiguredForTests(
            config('database.default'),
            config('database.connections.'.config('database.default').'.database'),
        );

        DatabaseSafeguard::assertConnectedTo(DB::selectOne('select database() as name')->name);

        return parent::setUpTraits();
    }
}
