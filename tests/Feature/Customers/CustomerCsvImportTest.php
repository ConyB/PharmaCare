<?php

use App\Enums\RecordStatus;
use App\Models\Customer;
use App\Models\Organization;
use App\Services\CsvImport\CsvImportService;
use App\Services\CsvImport\CustomerCsvImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

const CUSTOMER_HEADER = "name,phone,email,address,notes\n";

beforeEach(function () {
    Storage::fake('local');
    [$this->user, $this->organization] = signedInAs('admin');
});

/** One CSV row; any column can be replaced. */
function customerCsvRow(array $overrides = []): string
{
    $row = ['name' => 'Grace Nakato', 'phone' => '+256 700 111222', 'email' => 'grace@mail.test', 'address' => 'Plot 4', 'notes' => 'A note', ...$overrides];

    return implode(',', array_map(fn (string $cell) => '"'.str_replace('"', '""', $cell).'"', $row))."\n";
}

function uploadCustomers(object $test, string $content): string
{
    $test->post(route('imports.upload', 'customers'), ['file' => csvUpload($content, 'customers.csv')])->assertRedirect(route('customers.index'));

    return session('csv_import.customers.token');
}

function confirmCustomers(object $test, ?string $token)
{
    return $test->post(route('imports.confirm', 'customers'), ['token' => $token]);
}

/** @return list<?string> the error of every row of the preview */
function previewCustomerErrors(object $test, string $content): array
{
    $module = app(CustomerCsvImport::class);
    app(CsvImportService::class)->store($module, auth()->user(), csvUpload($content, 'customers.csv'));

    return array_column(app(CsvImportService::class)->preview($module, auth()->user())->rows, 'error');
}

test('the template is the headers only, the same for every role, as customers-import-template.csv', function (string $role) {
    signedInAs($role);

    $response = $this->get(route('imports.template', 'customers'))->assertOk();

    expect($response->getContent())->toBe("name,phone,email,address,notes\r\n")
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename="customers-import-template.csv"')
        ->and($response->headers->get('Content-Type'))->toContain('text/csv');
})->with(['admin', 'pharmacist', 'cashier']);

test('every role may upload and confirm', function (string $role) {
    signedInAs($role);

    $token = uploadCustomers($this, CUSTOMER_HEADER.customerCsvRow(['name' => 'By '.$role]));
    confirmCustomers($this, $token)->assertRedirect(route('customers.index'));

    expect(Customer::where('name', 'By '.$role)->exists())->toBeTrue();
})->with(['admin', 'pharmacist', 'cashier']);

test('guests are sent to the sign-in page on the customer import routes', function () {
    auth()->logout();

    $this->get(route('imports.template', 'customers'))->assertRedirect(route('login'));
    $this->post(route('imports.upload', 'customers'))->assertRedirect(route('login'));
    $this->post(route('imports.confirm', 'customers'))->assertRedirect(route('login'));
});

test('the import buttons and modal are on the customers page for every role, with the frozen help text', function (string $role) {
    signedInAs($role);

    $html = $this->get(route('customers.index'))->getContent();

    expect($html)->toContain('data-csv-open')->toContain('Import Customers CSV')->toContain('Download Template')
        ->toContain(route('imports.template', 'customers'))->toContain('id="csv-import"')
        ->toContain('New customers are Active. Phone and email are optional.')
        ->toContain('Required: name. Optional: phone, email, address, notes.');
})->with(['admin', 'pharmacist', 'cashier']);

test('the header buttons are in the frozen order', function () {
    $this->get(route('customers.index'))->assertSeeInOrder(['Import CSV', 'Download Template', 'Add Customer']);
});

test('valid rows are previewed with the prototype columns, then imported with the success toast after the commit', function () {
    $token = uploadCustomers($this, CUSTOMER_HEADER.customerCsvRow(['name' => 'First One'])
        .customerCsvRow(['name' => 'Second One', 'phone' => '', 'email' => '', 'address' => '', 'notes' => ''])
        .customerCsvRow(['name' => 'Bad Phone', 'phone' => 'abc']));

    $html = $this->get(route('customers.index'))->getContent();
    expect($html)->toContain('data-reopen')->toContain('3 total · 2 valid · 1 invalid')
        ->toContain('<th>name</th><th>phone</th><th>email</th>')
        ->toContain('Enter a valid phone number with at least 7 digits.');
    expect(Customer::count())->toBe(0);

    confirmCustomers($this, $token)->assertRedirect(route('customers.index'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => '2 customers imported; 1 invalid row skipped.']);

    $first = Customer::where('name', 'First One')->sole();
    expect($first->organization_id)->toBe($this->organization->id)
        ->and($first->status)->toBe(RecordStatus::Active)
        ->and($first->phone)->toBe('+256 700 111222')
        ->and($first->notes)->toBe('A note')
        ->and(Customer::where('name', 'Second One')->sole())->status->toBe(RecordStatus::Active)->phone->toBeNull()->notes->toBeNull()
        ->and(Customer::count())->toBe(2);
});

test('a single customer uses the singular in the toast', function () {
    confirmCustomers($this, uploadCustomers($this, CUSTOMER_HEADER.customerCsvRow()))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => '1 customer imported; 0 invalid rows skipped.']);
});

test('there is no status column: a file with one is refused as an unsupported column and nothing is saved', function () {
    $this->post(route('imports.upload', 'customers'), ['file' => csvUpload("name,status\nAnn,Inactive\n", 'customers.csv')])
        ->assertSessionHasErrors('file', 'Unsupported column: status.', 'csv_import');

    expect(Customer::count())->toBe(0);
});

test('every imported customer is Active', function () {
    confirmCustomers($this, uploadCustomers($this, CUSTOMER_HEADER.customerCsvRow(['name' => 'A']).customerCsvRow(['name' => 'B'])));

    expect(Customer::where('status', RecordStatus::Active)->count())->toBe(2);
});

test('each column follows the same rules and messages as the Add form', function (array $row, string $message) {
    expect(previewCustomerErrors($this, CUSTOMER_HEADER.customerCsvRow($row)))->toBe([$message]);
})->with([
    'no name' => [['name' => ''], 'Customer name is required.'],
    'a blank name' => [['name' => ' '], 'Customer name is required.'],
    'a long name' => [['name' => str_repeat('a', 151)], 'Customer name must not exceed 150 characters.'],
    'a short phone' => [['phone' => '123456'], 'Enter a valid phone number with at least 7 digits.'],
    'Arabic-Indic digits' => [['phone' => "\u{0661}\u{0662}\u{0663}\u{0664}\u{0665}\u{0666}\u{0667}"], 'Enter a valid phone number with at least 7 digits.'],
    'a long phone' => [['phone' => str_repeat('1', 31)], 'Phone must not exceed 30 characters.'],
    'a bad email' => [['email' => 'a@b'], 'Enter a valid email address of up to 150 characters.'],
    'a long email' => [['email' => str_repeat('a', 147).'@b.co'], 'Enter a valid email address of up to 150 characters.'],
    'a long address' => [['address' => str_repeat('a', 1001)], 'Address must not exceed 1000 characters.'],
    'long notes' => [['notes' => str_repeat('a', 1001)], 'Notes must not exceed 1000 characters.'],
]);

test('the first error of a row wins, in the order of the Add form', function () {
    expect(previewCustomerErrors($this, CUSTOMER_HEADER.customerCsvRow(['name' => '', 'phone' => 'x', 'email' => 'x'])))->toBe(['Customer name is required.'])
        ->and(previewCustomerErrors($this, CUSTOMER_HEADER.customerCsvRow(['name' => 'Ok', 'phone' => 'x', 'email' => 'x'])))->toBe(['Enter a valid phone number with at least 7 digits.']);
});

test('values are cleaned like the Add form: one line, capitals in the email kept, line breaks single', function () {
    confirmCustomers($this, uploadCustomers($this, CUSTOMER_HEADER.customerCsvRow(['name' => "  Spaced \u{00A0}  Out ", 'email' => 'Info@Acme.TEST', 'address' => "Line 1\r\nLine 2"])));

    $customer = Customer::sole();
    expect($customer->name)->toBe('Spaced Out')->and($customer->email)->toBe('Info@Acme.TEST')->and($customer->address)->toBe("Line 1\nLine 2");
});

test('an optional cell left empty is saved as null', function () {
    confirmCustomers($this, uploadCustomers($this, "name\nJust A Name\n"));

    $customer = Customer::sole();
    expect($customer->phone)->toBeNull()->and($customer->email)->toBeNull()->and($customer->address)->toBeNull()->and($customer->notes)->toBeNull();
});

test('there is no duplicate check, against saved customers or inside the file', function () {
    Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Grace Nakato', 'phone' => '+256 700 111222', 'email' => 'grace@mail.test']);

    $errors = previewCustomerErrors($this, CUSTOMER_HEADER.customerCsvRow().customerCsvRow().customerCsvRow(['name' => 'GRACE NAKATO']));

    expect($errors)->toBe([null, null, null]);

    confirmCustomers($this, session('csv_import.customers.token'));
    expect(Customer::where('name', 'Grace Nakato')->count())->toBe(4);   // the saved one and all three rows
});

test('a preview saves nothing', function () {
    previewCustomerErrors($this, CUSTOMER_HEADER.customerCsvRow(['name' => 'One']).customerCsvRow(['name' => 'Two']));

    expect(Customer::count())->toBe(0);
});

test('a file with only invalid rows imports nothing', function () {
    $token = uploadCustomers($this, CUSTOMER_HEADER.customerCsvRow(['name' => '']));

    confirmCustomers($this, $token)->assertSessionHasErrors('file', null, 'csv_import');

    expect(Customer::count())->toBe(0);
});

test('the organization comes from the user, never from the file: an organization_id column is unsupported', function () {
    $other = Organization::factory()->create();

    $this->post(route('imports.upload', 'customers'), ['file' => csvUpload("name,organization_id\nSneaky,{$other->id}\n", 'customers.csv')])
        ->assertSessionHasErrors('file', null, 'csv_import');

    expect(Customer::count())->toBe(0);
});

test('a column of the other modules is unsupported and a missing name column is refused', function () {
    $this->post(route('imports.upload', 'customers'), ['file' => csvUpload("name,contact_person\nX,Y\n", 'customers.csv')])->assertSessionHasErrors('file', null, 'csv_import');
    $this->post(route('imports.upload', 'customers'), ['file' => csvUpload("phone\n0700123456\n", 'customers.csv')])->assertSessionHasErrors('file', null, 'csv_import');
});

test('row numbers are the spreadsheet rows, blank lines counted', function () {
    $module = app(CustomerCsvImport::class);
    app(CsvImportService::class)->store($module, $this->user, csvUpload(CUSTOMER_HEADER."\n".customerCsvRow(['name' => 'After a blank row']), 'customers.csv'));

    expect(array_column(app(CsvImportService::class)->preview($module, $this->user)->rows, 'number'))->toBe([3]);
});

test('the preview shows name, phone and email only: the notes are never in it', function () {
    uploadCustomers($this, CUSTOMER_HEADER.customerCsvRow(['name' => 'Previewed', 'notes' => 'secret-preview-note', 'address' => 'secret-preview-address']));

    $html = $this->get(route('customers.index'))->getContent();

    expect($html)->toContain('Previewed')->not->toContain('secret-preview-note')->not->toContain('secret-preview-address');
});

test('the administrator and the pharmacist import the notes', function (string $role) {
    signedInAs($role);

    confirmCustomers($this, uploadCustomers($this, CUSTOMER_HEADER.customerCsvRow(['notes' => 'Imported note'])));

    expect(Customer::sole()->notes)->toBe('Imported note');
})->with(['admin', 'pharmacist']);

test('a cashier import never sets notes, and the notes cell is dropped before validation, so a too long value is not an error', function (string $notes) {
    signedInAs('cashier');

    $errors = previewCustomerErrors($this, CUSTOMER_HEADER.customerCsvRow(['notes' => $notes]));
    expect($errors)->toBe([null]);

    confirmCustomers($this, session('csv_import.customers.token'));
    expect(Customer::sole()->notes)->toBeNull();
})->with(['text' => 'Smuggled note', 'too long' => str_repeat('n', 5000)]);

test('the cashiers values for a customer have no notes key at all', function () {
    signedInAs('cashier');
    $attributes = null;
    Customer::creating(function (Customer $customer) use (&$attributes) {
        $attributes = array_keys($customer->getAttributes());
    });

    confirmCustomers($this, uploadCustomers($this, CUSTOMER_HEADER.customerCsvRow(['notes' => 'Smuggled'])));

    expect($attributes)->not->toContain('notes')->and($attributes)->toContain('name');
});

test('the confirm creates each customer through the same model method as the Add form', function () {
    confirmCustomers($this, uploadCustomers($this, CUSTOMER_HEADER.customerCsvRow(['name' => 'Via Import'])));

    $customer = Customer::sole();
    expect($customer->organization_id)->toBe($this->user->organization_id)->and($customer->status)->toBe(RecordStatus::Active);
});

test('U+FEFF in a CSV cell: what the import actually does (plan D14)', function () {
    // Unlike the form, the CSV does not pass through Laravel's TrimStrings middleware, and App\Support\Text::trim() does
    // not remove U+FEFF (JavaScript's trim() does). OBSERVED: at the ends of a cell it is kept in the name and the
    // address, the phone accepts it (it is JavaScript whitespace) and the email is refused. A BOM at the very start of
    // the FILE is removed by the parser.
    $bom = "\u{FEFF}";

    $errors = previewCustomerErrors($this, CUSTOMER_HEADER.customerCsvRow(['name' => $bom.'Ann'.$bom, 'phone' => $bom.'0700123456'.$bom, 'email' => $bom.'a@b.co', 'address' => $bom.'Street'.$bom]));
    expect($errors)->toBe(['Enter a valid email address of up to 150 characters.']);

    confirmCustomers($this, uploadCustomers($this, CUSTOMER_HEADER.customerCsvRow(['name' => $bom.'Ann'.$bom, 'phone' => $bom.'0700123456'.$bom, 'email' => '', 'address' => $bom.'Street'.$bom])));

    $customer = Customer::sole();
    expect($customer->name)->toBe($bom.'Ann'.$bom)->and($customer->phone)->toBe($bom.'0700123456'.$bom)->and($customer->address)->toBe($bom.'Street'.$bom)
        ->and($customer->telHref())->toBe('tel:0700123456');
});

test('a 1,000 row file needs about one query per row, with no per-row lookup', function () {
    $rows = '';
    foreach (range(1, 1000) as $number) {
        $rows .= customerCsvRow(['name' => 'Bulk '.$number]);
    }

    $module = app(CustomerCsvImport::class);
    app(CsvImportService::class)->store($module, $this->user, csvUpload(CUSTOMER_HEADER.$rows, 'customers.csv'));

    DB::enableQueryLog();
    $preview = app(CsvImportService::class)->preview($module, $this->user);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($preview->validCount())->toBe(1000)->and($queries)->toBeLessThanOrEqual(1010)->and(Customer::count())->toBe(0);
});
