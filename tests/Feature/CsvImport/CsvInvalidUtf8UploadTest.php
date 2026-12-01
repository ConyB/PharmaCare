<?php

use Illuminate\Support\Facades\Storage;

// CsvParser refuses a whole file that is not valid UTF-8 before any row is read, so the row cleaning never sees bad bytes.
// CsvUploadTest checks this for Categories only; this covers the other two importers that share the field rules.

beforeEach(function () {
    Storage::fake('local');
    signedInAdministrator();
});

test('an upload that is not valid UTF-8 is refused for categories, suppliers and medicines, and nothing is stored', function (string $module) {
    $this->post(route('imports.upload', $module), ['file' => csvUpload("name\nCaf\xE9\n", $module.'.csv')])->assertRedirect()
        ->assertSessionHasErrors(['file' => 'The CSV file must be saved as CSV UTF-8.'], null, 'csv_import');

    expect(Storage::disk('local')->allFiles())->toBe([])->and(session('csv_import.'.$module))->toBeNull();
})->with(['categories', 'suppliers', 'medicines']);
