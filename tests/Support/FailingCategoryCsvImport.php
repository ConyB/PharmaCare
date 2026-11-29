<?php

namespace Tests\Support;

use App\Models\User;
use App\Services\CsvImport\CategoryCsvImport;
use RuntimeException;

/**
 * The categories import, but createRecord() throws on the Nth call: it proves that a preview and a
 * confirm that fail half way save nothing.
 */
class FailingCategoryCsvImport extends CategoryCsvImport
{
    public static int $failOnCall = 3;

    private int $calls = 0;

    public function createRecord(array $values, User $user): void
    {
        $this->calls++;

        if ($this->calls === self::$failOnCall) {
            throw new RuntimeException('simulated failure at row '.$this->calls);
        }

        parent::createRecord($values, $user);
    }
}
