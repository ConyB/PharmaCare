<?php

use App\Enums\RecordStatus;
use App\Models\Organization;
use App\Models\Supplier;
use App\Services\CsvImport\CsvImportService;
use App\Services\CsvImport\SupplierCsvImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

const SUPPLIER_HEADER = "name,contact_person,phone,email,address,notes,status\n";

beforeEach(function () {
    Storage::fake('local');
    [$this->user, $this->organization] = signedInAs('admin');
});

/** One CSV row; any column can be replaced. */
function supplierCsvRow(array $overrides = []): string
{
    $row = ['name' => 'Acme Pharma', 'contact_person' => 'Jane Doe', 'phone' => '+256 700 000000', 'email' => 'info@acme.test', 'address' => 'Plot 1', 'notes' => '', 'status' => '', ...$overrides];

    return implode(',', array_map(fn (string $cell) => '"'.str_replace('"', '""', $cell).'"', $row))."\n";
}

function uploadSuppliers(object $test, string $content): string
{
    $test->post(route('imports.upload', 'suppliers'), ['file' => csvUpload($content, 'suppliers.csv')])->assertRedirect(route('suppliers.index'));

    return session('csv_import.suppliers.token');
}

function confirmSuppliers(object $test, ?string $token)
{
    return $test->post(route('imports.confirm', 'suppliers'), ['token' => $token]);
}

/** @return list<?string> the error of every row of the preview */
function previewSupplierErrors(object $test, string $content): array
{
    $module = app(SupplierCsvImport::class);
    app(CsvImportService::class)->store($module, $test->user, csvUpload($content, 'suppliers.csv'));

    return array_column(app(CsvImportService::class)->preview($module, $test->user)->rows, 'error');
}

test('the template is the headers only, as suppliers-import-template.csv', function () {
    $response = $this->get(route('imports.template', 'suppliers'))->assertOk();

    expect($response->getContent())->toBe("name,contact_person,phone,email,address,notes,status\r\n")
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename="suppliers-import-template.csv"')
        ->and($response->headers->get('Content-Type'))->toContain('text/csv');
});

test('only the administrator may import or download the template; the pharmacist and the cashier get 403 on every import route', function (string $role) {
    signedInAs($role);

    $this->get(route('imports.template', 'suppliers'))->assertForbidden();
    $this->post(route('imports.upload', 'suppliers'), ['file' => csvUpload(SUPPLIER_HEADER.supplierCsvRow(), 'suppliers.csv')])->assertForbidden();
    $this->post(route('imports.confirm', 'suppliers'), ['token' => 'x'])->assertForbidden();

    expect(Storage::disk('local')->allFiles())->toBe([])->and(Supplier::count())->toBe(0);
})->with(['pharmacist', 'cashier']);

test('guests are sent to the sign-in page on the supplier import routes', function () {
    auth()->logout();

    $this->get(route('imports.template', 'suppliers'))->assertRedirect(route('login'));
    $this->post(route('imports.upload', 'suppliers'))->assertRedirect(route('login'));
    $this->post(route('imports.confirm', 'suppliers'))->assertRedirect(route('login'));
});

test('the import buttons and modal are on the suppliers page for the administrator only', function () {
    $html = $this->get(route('suppliers.index'))->getContent();

    expect($html)->toContain('data-csv-open')->toContain('Import Suppliers CSV')->toContain('Download Template')
        ->toContain(route('imports.template', 'suppliers'))->toContain('id="csv-import"')
        ->toContain('Status: Active or Inactive. Blank status becomes Active.')
        ->toContain('Required: name. Optional: contact_person, phone, email, address, notes, status.');

    signedInAs('pharmacist');
    $html = $this->get(route('suppliers.index'))->getContent();

    expect($html)->not->toContain('data-csv-open')->not->toContain('csv-import')->not->toContain('Download Template');
});

test('valid rows are previewed with the prototype columns, then imported with the success toast after the commit', function () {
    $token = uploadSuppliers($this, SUPPLIER_HEADER.supplierCsvRow(['name' => 'First Co'])
        .supplierCsvRow(['name' => 'Second Co', 'contact_person' => '', 'phone' => '', 'email' => '', 'address' => '', 'status' => 'inactive'])
        .supplierCsvRow(['name' => 'Bad Phone', 'phone' => 'abc']));

    $html = $this->get(route('suppliers.index'))->getContent();
    expect($html)->toContain('data-reopen')->toContain('3 total · 2 valid · 1 invalid')
        ->toContain('<th>name</th><th>contact_person</th><th>phone</th>')
        ->toContain('Enter a valid business phone number.');
    expect(Supplier::count())->toBe(0);

    confirmSuppliers($this, $token)->assertRedirect(route('suppliers.index'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => '2 suppliers imported; 1 invalid row skipped.']);

    $first = Supplier::where('name', 'First Co')->sole();
    expect($first->organization_id)->toBe($this->organization->id)
        ->and($first->status)->toBe(RecordStatus::Active)
        ->and($first->phone)->toBe('+256 700 000000')
        ->and(Supplier::where('name', 'Second Co')->sole())->status->toBe(RecordStatus::Inactive)->contact_person->toBeNull()->phone->toBeNull()
        ->and(Supplier::count())->toBe(2);
});

test('a single supplier uses the singular in the toast', function () {
    confirmSuppliers($this, uploadSuppliers($this, SUPPLIER_HEADER.supplierCsvRow()))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => '1 supplier imported; 0 invalid rows skipped.']);
});

test('the status column: blank is Active, any case works, anything else is an error', function () {
    $errors = previewSupplierErrors($this, SUPPLIER_HEADER
        .supplierCsvRow(['name' => 'A', 'status' => ''])
        .supplierCsvRow(['name' => 'B', 'status' => 'ACTIVE'])
        .supplierCsvRow(['name' => 'C', 'status' => 'Inactive'])
        .supplierCsvRow(['name' => 'D', 'status' => 'iNaCtIvE'])
        .supplierCsvRow(['name' => 'E', 'status' => 'Archived'])
        .supplierCsvRow(['name' => 'F', 'status' => 'Active Inactive']));

    expect($errors)->toBe([null, null, null, null, 'Choose a valid status.', 'Choose a valid status.']);
});

test('each column follows the same rules and messages as the Add form', function (array $row, string $message) {
    expect(previewSupplierErrors($this, SUPPLIER_HEADER.supplierCsvRow($row)))->toBe([$message]);
})->with([
    'no name' => [['name' => ''], 'Supplier name is required.'],
    'a blank name' => [['name' => ' '], 'Supplier name is required.'],
    'a long name' => [['name' => str_repeat('a', 181)], 'Supplier name must not exceed 180 characters.'],
    'a long contact person' => [['contact_person' => str_repeat('a', 151)], 'Contact person must not exceed 150 characters.'],
    'a bad phone' => [['phone' => '12345'], 'Enter a valid business phone number.'],
    'Arabic-Indic digits' => [['phone' => "\u{0661}\u{0662}\u{0663}\u{0664}\u{0665}\u{0666}\u{0667}"], 'Enter a valid business phone number.'],
    'a bad email' => [['email' => 'a@b'], 'Enter a valid email address.'],
    'a long email' => [['email' => str_repeat('a', 146).'@b.co'], 'Enter a valid email address.'],
    'a long address' => [['address' => str_repeat('a', 1001)], 'Address must not exceed 1000 characters.'],
    'long notes' => [['notes' => str_repeat('a', 1001)], 'Notes must not exceed 1000 characters.'],
]);

test('the first error of a row wins, in the order of the Add form', function () {
    expect(previewSupplierErrors($this, SUPPLIER_HEADER.supplierCsvRow(['name' => '', 'phone' => 'x', 'email' => 'x'])))->toBe(['Supplier name is required.'])
        ->and(previewSupplierErrors($this, SUPPLIER_HEADER.supplierCsvRow(['name' => 'Ok', 'phone' => 'x', 'email' => 'x'])))->toBe(['Enter a valid business phone number.']);
});

test('values are cleaned like the Add form: one line, capitals in the email kept, line breaks single', function () {
    $token = uploadSuppliers($this, SUPPLIER_HEADER.supplierCsvRow(['name' => "  Spaced \u{00A0}  Out ", 'email' => 'Info@Acme.TEST', 'address' => "Line 1\r\nLine 2"]));
    confirmSuppliers($this, $token);

    $supplier = Supplier::sole();
    expect($supplier->name)->toBe('Spaced Out')->and($supplier->email)->toBe('Info@Acme.TEST')->and($supplier->address)->toBe("Line 1\nLine 2");
});

test('duplicates are found against saved suppliers, inactive ones included, and against earlier valid rows of the file', function () {
    Supplier::factory()->inactive()->create(['organization_id' => $this->organization->id, 'name' => 'Saved Co']);

    $errors = previewSupplierErrors($this, SUPPLIER_HEADER
        .supplierCsvRow(['name' => 'saved CO'])
        .supplierCsvRow(['name' => 'Fresh Co'])
        .supplierCsvRow(['name' => '  FRESH   co '])
        .supplierCsvRow(['name' => 'Fresh Cö'])
        .supplierCsvRow(['name' => 'Another']));

    expect($errors)->toBe(['A supplier with this name already exists.', null, 'A supplier with this name already exists.', 'A supplier with this name already exists.', null]);
});

test('an invalid row does not make its name a duplicate for a later row', function () {
    expect(previewSupplierErrors($this, SUPPLIER_HEADER.supplierCsvRow(['name' => 'Same', 'phone' => 'bad']).supplierCsvRow(['name' => 'Same'])))
        ->toBe(['Enter a valid business phone number.', null]);
});

test('the same name in another organization is not a duplicate', function () {
    Supplier::factory()->create(['organization_id' => Organization::factory()->create()->id, 'name' => 'Elsewhere']);

    expect(previewSupplierErrors($this, SUPPLIER_HEADER.supplierCsvRow(['name' => 'Elsewhere'])))->toBe([null]);
});

test('a preview saves nothing', function () {
    previewSupplierErrors($this, SUPPLIER_HEADER.supplierCsvRow(['name' => 'One']).supplierCsvRow(['name' => 'Two']));

    expect(Supplier::count())->toBe(0)->and(DB::table('suppliers')->count())->toBe(0);
});

test('a supplier saved between the preview and the confirm is skipped as a duplicate', function () {
    $token = uploadSuppliers($this, SUPPLIER_HEADER.supplierCsvRow(['name' => 'Late Arrival']).supplierCsvRow(['name' => 'Other One']));

    Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'late arrival']);

    confirmSuppliers($this, $token)->assertSessionHas('toast', ['type' => 'success', 'message' => '1 supplier imported; 1 invalid row skipped.']);

    expect(Supplier::count())->toBe(2)->and(Supplier::where('name', 'Other One')->exists())->toBeTrue()
        ->and(Supplier::whereIn('name', ['Late Arrival', 'late arrival'])->count())->toBe(1);
});

test('a file with only invalid rows imports nothing', function () {
    $token = uploadSuppliers($this, SUPPLIER_HEADER.supplierCsvRow(['name' => '']));

    confirmSuppliers($this, $token)->assertSessionHasErrors('file', null, 'csv_import');

    expect(Supplier::count())->toBe(0);
});

test('the organization comes from the user, never from the file: an organization_id column is unsupported', function () {
    $other = Organization::factory()->create();

    $this->post(route('imports.upload', 'suppliers'), ['file' => csvUpload("name,organization_id\nSneaky,{$other->id}\n", 'suppliers.csv')])
        ->assertSessionHasErrors('file', null, 'csv_import');

    expect(Supplier::count())->toBe(0);
});

test('a column of the other modules is unsupported and a missing name column is refused', function () {
    $this->post(route('imports.upload', 'suppliers'), ['file' => csvUpload("name,category_name\nX,Y\n", 'suppliers.csv')])->assertSessionHasErrors('file', null, 'csv_import');
    $this->post(route('imports.upload', 'suppliers'), ['file' => csvUpload("phone\n0700123456\n", 'suppliers.csv')])->assertSessionHasErrors('file', null, 'csv_import');
});

test('row numbers are the spreadsheet rows, blank lines counted', function () {
    $module = app(SupplierCsvImport::class);
    app(CsvImportService::class)->store($module, $this->user, csvUpload(SUPPLIER_HEADER."\n".supplierCsvRow(['name' => 'After a blank row']), 'suppliers.csv'));

    $rows = app(CsvImportService::class)->preview($module, $this->user)->rows;

    expect(array_column($rows, 'number'))->toBe([3]);
});

test('the row check takes the organization row lock before it reads anything else', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    app(SupplierCsvImport::class)->validateRow(['name' => 'Lock First', 'contact_person' => '', 'phone' => '', 'email' => '', 'address' => '', 'notes' => '', 'status' => ''], $this->user);

    expect($queries[0])->toContain('from `organizations`')->toContain('for update')->and($queries[1])->toContain('from `suppliers`');
});

test('the confirm creates each supplier through the same model method as the Add form', function () {
    confirmSuppliers($this, uploadSuppliers($this, SUPPLIER_HEADER.supplierCsvRow(['name' => 'Via Import', 'status' => 'Inactive'])));

    $supplier = Supplier::sole();
    expect($supplier->organization_id)->toBe($this->user->organization_id)->and($supplier->status)->toBe(RecordStatus::Inactive);
});
