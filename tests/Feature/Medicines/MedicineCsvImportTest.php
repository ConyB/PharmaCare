<?php

use App\Enums\RecordStatus;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\Organization;
use App\Services\CsvImport\CsvImportService;
use App\Services\CsvImport\MedicineCsvImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

const MEDICINE_HEADER = "name,generic_name,category_name,dosage_form,strength,unit,selling_price,reorder_level,description,status\n";

beforeEach(function () {
    Storage::fake('local');
    [$this->user, $this->organization] = signedInAs('admin');
    $this->pain = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Pain Relief']);
});

/** One CSV row for the Pain Relief category; any column can be replaced. */
function medicineRow(array $overrides = []): string
{
    $row = ['name' => 'Panadol', 'generic_name' => 'Paracetamol', 'category_name' => 'Pain Relief', 'dosage_form' => 'Tablet', 'strength' => '500 mg',
        'unit' => 'Pack', 'selling_price' => '25000', 'reorder_level' => '20', 'description' => '', 'status' => '', ...$overrides];

    return implode(',', array_map(fn (string $cell) => '"'.str_replace('"', '""', $cell).'"', $row))."\n";
}

function uploadMedicines(object $test, string $content): string
{
    $test->post(route('imports.upload', 'medicines'), ['file' => csvUpload($content, 'medicines.csv')])->assertRedirect(route('medicines.index'));

    return session('csv_import.medicines.token');
}

function confirmMedicines(object $test, ?string $token)
{
    return $test->post(route('imports.confirm', 'medicines'), ['token' => $token]);
}

test('the template is the headers only, as medicines-import-template.csv', function () {
    $response = $this->get(route('imports.template', 'medicines'))->assertOk();

    expect($response->getContent())->toBe("name,generic_name,category_name,dosage_form,strength,unit,selling_price,reorder_level,description,status\r\n")
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename="medicines-import-template.csv"');
});

test('the administrator and the pharmacist may import and download the template; the cashier gets 403 on every import route', function (string $role, bool $allowed) {
    signedInAs($role);

    $template = $this->get(route('imports.template', 'medicines'));
    $upload = $this->post(route('imports.upload', 'medicines'), ['file' => csvUpload(MEDICINE_HEADER.medicineRow(), 'medicines.csv')]);
    $confirm = $this->post(route('imports.confirm', 'medicines'), ['token' => 'x']);

    if ($allowed) {
        $template->assertOk();
        $upload->assertRedirect(route('medicines.index'));
    } else {
        $template->assertForbidden();
        $upload->assertForbidden();
        $confirm->assertForbidden();
        expect(Storage::disk('local')->allFiles())->toBe([])->and(Medicine::count())->toBe(0);
    }
})->with([['admin', true], ['pharmacist', true], ['cashier', false]]);

test('guests are sent to the sign-in page on the medicine import routes', function () {
    auth()->logout();

    $this->get(route('imports.template', 'medicines'))->assertRedirect(route('login'));
    $this->post(route('imports.upload', 'medicines'))->assertRedirect(route('login'));
    $this->post(route('imports.confirm', 'medicines'))->assertRedirect(route('login'));
});

test('the import buttons and modal are on the medicines page for the administrator and the pharmacist, not the cashier', function (string $role, bool $shown) {
    signedInAs($role);

    $html = $this->get(route('medicines.index'))->assertOk()->getContent();

    expect(str_contains($html, 'data-csv-open'))->toBe($shown)
        ->and(str_contains($html, 'Import Medicines CSV'))->toBe($shown)
        ->and(str_contains($html, route('imports.template', 'medicines')))->toBe($shown);
})->with([['admin', true], ['pharmacist', true], ['cashier', false]]);

test('a preview saves nothing and shows each row with its reason', function () {
    uploadMedicines($this, MEDICINE_HEADER.medicineRow().medicineRow(['name' => 'Bad', 'category_name' => 'Nowhere']));

    expect(Medicine::count())->toBe(0);

    $this->get(route('medicines.index'))->assertSee('2 total · 1 valid · 1 invalid')->assertSee('Choose an active medicine category.')->assertSee('Panadol')->assertSee('Pain Relief');
});

test('confirm saves the valid rows for the signed-in organization with the standard spelling and reports both counts', function () {
    $token = uploadMedicines($this, MEDICINE_HEADER
        .medicineRow(['name' => '  Brufen   Forte ', 'dosage_form' => 'syrup', 'unit' => 'BOTTLE', 'selling_price' => '1500.50', 'reorder_level' => '0', 'description' => 'Anti-inflammatory'])
        .medicineRow(['name' => '', 'strength' => ''])
        .medicineRow(['name' => 'Cetrine', 'generic_name' => '']));

    confirmMedicines($this, $token)
        ->assertRedirect(route('medicines.index'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => '2 medicines imported; 1 invalid row skipped.']);

    $brufen = Medicine::where('name', 'Brufen Forte')->sole();
    expect(Medicine::count())->toBe(2)
        ->and($brufen->organization_id)->toBe($this->organization->id)
        ->and($brufen->medicine_category_id)->toBe($this->pain->id)
        ->and($brufen->dosage_form)->toBe('Syrup')
        ->and($brufen->unit)->toBe('Bottle')
        ->and($brufen->selling_price)->toBe('1500.50')
        ->and($brufen->reorder_level)->toBe(0)
        ->and($brufen->description)->toBe('Anti-inflammatory')
        ->and($brufen->status)->toBe(RecordStatus::Active)
        ->and(Medicine::where('name', 'Cetrine')->sole()->generic_name)->toBeNull();
});

test('a row error is the first failing rule with the Add forms message', function (array $row, string $message) {
    $token = uploadMedicines($this, MEDICINE_HEADER.medicineRow($row));

    $this->get(route('medicines.index'))->assertSee($message);
    confirmMedicines($this, $token)->assertSessionHasErrors('file', null, 'csv_import');
    expect(Medicine::count())->toBe(0);
})->with([
    'no name' => [['name' => ''], 'Medicine name is required.'],
    'long name' => [['name' => str_repeat('n', 181)], 'Medicine name must not exceed 180 characters.'],
    'long generic name' => [['generic_name' => str_repeat('g', 181)], 'Generic name must not exceed 180 characters.'],
    'unknown category' => [['category_name' => 'Nowhere'], 'Choose an active medicine category.'],
    'blank category' => [['category_name' => ''], 'Choose an active medicine category.'],
    'bad dosage form' => [['dosage_form' => 'Lozenge'], 'Choose a valid dosage form.'],
    'blank dosage form' => [['dosage_form' => ''], 'Dosage form is required.'],
    'no strength' => [['strength' => ''], 'Strength is required.'],
    'long strength' => [['strength' => str_repeat('5', 81)], 'Strength must not exceed 80 characters.'],
    'bad unit' => [['unit' => 'Box'], 'Choose a valid unit.'],
    'price with UGX' => [['selling_price' => 'UGX 500'], 'Enter a valid non-negative selling price.'],
    'price with a comma' => [['selling_price' => '25,000'], 'Enter a valid non-negative selling price.'],
    'negative price' => [['selling_price' => '-5'], 'Enter a valid non-negative selling price.'],
    'three decimals' => [['selling_price' => '1.001'], 'Enter a valid non-negative selling price.'],
    'blank price' => [['selling_price' => ''], 'Enter a valid non-negative selling price.'],
    'fractional reorder level' => [['reorder_level' => '2.5'], 'Enter a whole non-negative reorder level.'],
    'reorder level above the maximum' => [['reorder_level' => '4294967296'], 'Enter a whole non-negative reorder level.'],
    'blank reorder level' => [['reorder_level' => ''], 'Enter a whole non-negative reorder level.'],
    'long description' => [['description' => str_repeat('d', 501)], 'Description must not exceed 500 characters.'],
    'unknown status' => [['status' => 'banana'], 'Choose a valid status.'],
]);

test('a reorder level with leading zeros is imported as the number', function () {
    $token = uploadMedicines($this, MEDICINE_HEADER.medicineRow(['name' => 'Seven', 'reorder_level' => '007']));

    confirmMedicines($this, $token)->assertSessionHas('toast.message', '1 medicine imported; 0 invalid rows skipped.');

    expect(Medicine::where('name', 'Seven')->sole()->reorder_level)->toBe(7);
});

test('category_name matches an active category without regard to case or accents and a category is never created', function () {
    MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Café Care']);
    $token = uploadMedicines($this, MEDICINE_HEADER.medicineRow(['category_name' => 'PAIN   relief ']).medicineRow(['name' => 'Second', 'category_name' => 'cafe care']).medicineRow(['name' => 'Third', 'category_name' => 'Unknown Cat']));

    confirmMedicines($this, $token);

    expect(Medicine::where('name', 'Panadol')->sole()->medicine_category_id)->toBe($this->pain->id)
        ->and(Medicine::where('name', 'Second')->sole()->category->name)->toBe('Café Care')
        ->and(Medicine::where('name', 'Third')->exists())->toBeFalse()
        ->and(MedicineCategory::forOrganization($this->organization->id)->count())->toBe(2);
});

test('an inactive category and another organizations category are rejected', function () {
    MedicineCategory::factory()->inactive()->create(['organization_id' => $this->organization->id, 'name' => 'Retired']);
    MedicineCategory::factory()->create(['name' => 'Elsewhere']);
    $token = uploadMedicines($this, MEDICINE_HEADER.medicineRow(['category_name' => 'Retired']).medicineRow(['name' => 'B', 'category_name' => 'Elsewhere']));

    $this->get(route('medicines.index'))->assertSee('0 valid · 2 invalid');
    confirmMedicines($this, $token);

    expect(Medicine::count())->toBe(0)->and(MedicineCategory::count())->toBe(3);
});

test('an administrator: a blank status is Active, any case of Inactive works and an unknown value is an error', function () {
    $token = uploadMedicines($this, MEDICINE_HEADER.medicineRow(['name' => 'A', 'status' => '']).medicineRow(['name' => 'B', 'status' => 'INACTIVE']).medicineRow(['name' => 'C', 'status' => 'active']).medicineRow(['name' => 'D', 'status' => 'Archived']));

    confirmMedicines($this, $token)->assertSessionHas('toast.message', '3 medicines imported; 1 invalid row skipped.');

    expect(Medicine::where('name', 'A')->sole()->status)->toBe(RecordStatus::Active)
        ->and(Medicine::where('name', 'B')->sole()->status)->toBe(RecordStatus::Inactive)
        ->and(Medicine::where('name', 'C')->sole()->status)->toBe(RecordStatus::Active)
        ->and(Medicine::where('name', 'D')->exists())->toBeFalse();
});

test('a pharmacist: the status column is ignored and every row is Active', function (string $status) {
    [, $organization] = signedInAs('pharmacist');
    MedicineCategory::factory()->create(['organization_id' => $organization->id, 'name' => 'Pain Relief']);

    $token = uploadMedicines($this, MEDICINE_HEADER.medicineRow(['name' => 'A', 'status' => $status]));
    confirmMedicines($this, $token)->assertSessionHas('toast.message', '1 medicine imported; 0 invalid rows skipped.');

    expect(Medicine::forOrganization($organization->id)->sole()->status)->toBe(RecordStatus::Active);
})->with(['Inactive', 'banana', '']);

test('duplicates are rejected against saved medicines and against earlier valid rows in the file', function () {
    Medicine::factory()->inactive()->create(['organization_id' => $this->organization->id, 'medicine_category_id' => $this->pain->id, 'name' => 'Saved One', 'strength' => '5 mg', 'dosage_form' => 'Tablet']);
    $token = uploadMedicines($this, MEDICINE_HEADER
        .medicineRow(['name' => 'saved   ONE', 'strength' => '5 MG'])             // saved (inactive) medicine
        .medicineRow(['name' => 'Fresh'])                                          // valid
        .medicineRow(['name' => 'FRESH'])                                          // same as the row above
        .medicineRow(['name' => 'Fresh', 'strength' => '250 mg'])                  // another strength: fine
        .medicineRow(['name' => 'Fresh', 'dosage_form' => 'Syrup']));              // another dosage form: fine

    $html = $this->get(route('medicines.index'))->assertSee('5 total · 3 valid · 2 invalid')->getContent();
    expect(substr_count($html, 'A medicine with this name, strength and dosage form already exists.'))->toBe(2);

    confirmMedicines($this, $token);
    expect(Medicine::count())->toBe(4);
});

test('a medicine that is saved between the preview and the confirm is skipped at the confirm', function () {
    $token = uploadMedicines($this, MEDICINE_HEADER.medicineRow(['name' => 'Late Twin']).medicineRow(['name' => 'Other']));

    Medicine::factory()->create(['organization_id' => $this->organization->id, 'medicine_category_id' => $this->pain->id, 'name' => 'Late Twin', 'strength' => '500 mg', 'dosage_form' => 'Tablet']);
    confirmMedicines($this, $token)->assertSessionHas('toast.message', '1 medicine imported; 1 invalid row skipped.');

    expect(Medicine::where('name', 'Late Twin')->count())->toBe(1)->and(Medicine::where('name', 'Other')->exists())->toBeTrue();
});

test('a category deactivated between the preview and the confirm makes its rows invalid at the confirm', function () {
    $token = uploadMedicines($this, MEDICINE_HEADER.medicineRow());
    $this->get(route('medicines.index'))->assertSee('1 total · 1 valid · 0 invalid');

    $this->pain->forceFill(['status' => RecordStatus::Inactive])->save();
    confirmMedicines($this, $token)->assertRedirect(route('medicines.index'))->assertSessionHasErrors('file', null, 'csv_import');

    expect(Medicine::count())->toBe(0);
});

test('a file can not name an organization: an organization_id column is refused and nothing is stored', function () {
    $other = Organization::factory()->create();

    $this->post(route('imports.upload', 'medicines'), ['file' => csvUpload("name,category_name,dosage_form,strength,unit,selling_price,reorder_level,organization_id
X,Pain Relief,Tablet,5 mg,Pack,1,1,{$other->id}
", 'medicines.csv')])
        ->assertRedirect(route('medicines.index'));

    $this->get(route('medicines.index'))->assertSee('Unsupported column: organization_id.');
    expect(Medicine::count())->toBe(0)->and(session('csv_import.medicines'))->toBeNull();
});

test('every row of the preview takes the organization lock first, inside a transaction that is rolled back', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    app(CsvImportService::class)->store(app(MedicineCsvImport::class), $this->user, csvUpload(MEDICINE_HEADER.medicineRow().medicineRow(['name' => 'Two']), 'medicines.csv'));
    $queries = [];
    app(CsvImportService::class)->preview(app(MedicineCsvImport::class), $this->user);

    $locks = array_keys(array_filter($queries, fn (string $sql) => str_contains($sql, 'from `organizations`') && str_contains($sql, 'for update')));
    $firstRead = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'from `medicine_categories`') || str_contains($sql, 'from `medicines`')));

    expect(count($locks))->toBe(2)->and($locks[0])->toBeLessThan($firstRead)->and(Medicine::count())->toBe(0);
});
