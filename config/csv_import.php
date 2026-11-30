<?php

use App\Services\CsvImport\CategoryCsvImport;
use App\Services\CsvImport\CustomerCsvImport;
use App\Services\CsvImport\MedicineCsvImport;
use App\Services\CsvImport\SupplierCsvImport;

return [

    /*
    | The PRIVATE disk the uploaded CSV files wait on between the preview and the confirm.
    | Locally this is the `local` disk (storage/app/private, never served). On Laravel Cloud attach a
    | private bucket, give it a disk name and set CSV_IMPORT_DISK to that name: the default disk is not
    | assumed to be private. The `public` disk (or any disk with public visibility) is refused.
    */
    'disk' => env('CSV_IMPORT_DISK', 'local'),

    'directory' => 'csv-imports',

    // An upload expires after this many minutes; expired files are deleted whenever a new CSV is uploaded.
    'expires_after_minutes' => 60,

    // The modules that offer CSV import: slug => class (App\Services\CsvImport\CsvImportModule).
    'modules' => [
        'categories' => CategoryCsvImport::class,
        'medicines' => MedicineCsvImport::class,
        'suppliers' => SupplierCsvImport::class,
        'customers' => CustomerCsvImport::class,
    ],

];
