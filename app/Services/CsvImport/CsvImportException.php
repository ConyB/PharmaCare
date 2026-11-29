<?php

namespace App\Services\CsvImport;

use RuntimeException;

/**
 * A reason an upload or a confirm cannot go on, written for the person using the screen
 * (never SQL, paths or exception text). `$kind` tells the controller how to show it:
 *  - file:    shown inside the import modal (a bad file, a failed import)
 *  - stale:   a newer file was uploaded since this preview; warning toast, newest preview shown
 *  - expired: the upload is gone or older than 60 minutes; warning toast
 *  - done:    this file was already imported, or is being imported right now; info toast
 */
class CsvImportException extends RuntimeException
{
    public function __construct(string $message, public readonly string $kind = 'file')
    {
        parent::__construct($message);
    }
}
