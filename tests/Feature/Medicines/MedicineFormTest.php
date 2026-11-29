<?php

use App\Enums\RecordStatus;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\Organization;

beforeEach(function () {
    [$this->user, $this->organization] = signedInAs('admin');
    $this->category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Pain Relief']);
});

function medicinePayload(object $test, array $overrides = []): array
{
    return [
        'name' => 'Panadol',
        'generic_name' => 'Paracetamol',
        'medicine_category_id' => $test->category->id,
        'dosage_form' => 'Tablet',
        'strength' => '500 mg',
        'unit' => 'Pack',
        'selling_price' => '25000',
        'reorder_level' => '20',
        'description' => 'For pain and fever.',
        'status' => 'Active',
        '_page_form' => 'medicine', // the marker the real form posts, so a failure shows the shared error toast
        ...$overrides,
    ];
}

function addMedicine(object $test, array $overrides = [], array $extra = [])
{
    return $test->from(route('medicines.create'))->post(route('medicines.store'), [...medicinePayload($test, $overrides), ...$extra]);
}

test('adding a medicine saves it for the signed-in organization, opens its details and flashes the success toast', function () {
    $response = addMedicine($this, ['name' => 'Vitamin C', 'status' => 'Inactive']);

    $medicine = Medicine::sole();
    $response->assertRedirect(route('medicines.show', $medicine))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Medicine added successfully.']);

    expect($medicine->name)->toBe('Vitamin C')
        ->and($medicine->generic_name)->toBe('Paracetamol')
        ->and($medicine->medicine_category_id)->toBe($this->category->id)
        ->and($medicine->dosage_form)->toBe('Tablet')
        ->and($medicine->strength)->toBe('500 mg')
        ->and($medicine->unit)->toBe('Pack')
        ->and($medicine->selling_price)->toBe('25000.00')
        ->and($medicine->reorder_level)->toBe(20)
        ->and($medicine->status)->toBe(RecordStatus::Inactive)
        ->and($medicine->organization_id)->toBe($this->organization->id);
});

test('an injected organization, id or timestamp is ignored on add and on edit', function () {
    $other = Organization::factory()->create();

    addMedicine($this, [], ['organization_id' => $other->id, 'id' => 999, 'created_at' => '2001-01-01'])->assertSessionHasNoErrors();
    $medicine = Medicine::sole();
    expect($medicine->organization_id)->toBe($this->organization->id)->and($medicine->id)->not->toBe(999)->and($medicine->created_at->year)->not->toBe(2001);

    $this->put(route('medicines.update', $medicine), [...medicinePayload($this, ['name' => 'Renamed']), 'organization_id' => $other->id])->assertSessionHasNoErrors();
    expect($medicine->fresh()->organization_id)->toBe($this->organization->id)->and($medicine->fresh()->name)->toBe('Renamed');
});

test('the text fields are trimmed and their spaces collapsed, including a non-breaking space', function () {
    addMedicine($this, ['name' => "  Eye \t  Drops\u{00A0}\u{00A0}Plus  ", 'strength' => '  0.5  % ', 'generic_name' => '   ', 'description' => "  line one\r\nline two  "]);

    $medicine = Medicine::sole();
    expect($medicine->name)->toBe('Eye Drops Plus')->and($medicine->strength)->toBe('0.5 %')->and($medicine->generic_name)->toBeNull()
        ->and($medicine->description)->toBe("line one\nline two");
});

test('every field rule and its message', function (string $field, mixed $value, string $message) {
    addMedicine($this, [$field => $value])->assertSessionHasErrors([$field => $message]);

    expect(Medicine::count())->toBe(0);
})->with([
    'name empty' => ['name', '', 'Medicine name is required.'],
    'name only spaces' => ['name', '   ', 'Medicine name is required.'],
    'name a list' => ['name', ['a'], 'Medicine name is required.'],
    'name 181 characters' => ['name', str_repeat('a', 181), 'Medicine name must not exceed 180 characters.'],
    'generic name 181 characters' => ['generic_name', str_repeat('a', 181), 'Generic name must not exceed 180 characters.'],
    'generic name a list' => ['generic_name', ['a'], 'Generic name must not exceed 180 characters.'],
    'category missing' => ['medicine_category_id', '', 'Choose an active medicine category.'],
    'category text' => ['medicine_category_id', 'abc', 'Choose an active medicine category.'],
    'category unknown' => ['medicine_category_id', '999999', 'Choose an active medicine category.'],
    'category huge' => ['medicine_category_id', '99999999999999999999', 'Choose an active medicine category.'],
    'category a list' => ['medicine_category_id', ['1'], 'Choose an active medicine category.'],
    'dosage form missing' => ['dosage_form', '', 'Dosage form is required.'],
    'dosage form not in the list' => ['dosage_form', 'Lozenge', 'Choose a valid dosage form.'],
    'strength missing' => ['strength', '', 'Strength is required.'],
    'strength 81 characters' => ['strength', str_repeat('5', 81), 'Strength must not exceed 80 characters.'],
    'unit missing' => ['unit', '', 'Unit is required.'],
    'unit not in the list' => ['unit', 'Box', 'Choose a valid unit.'],
    'price missing' => ['selling_price', '', 'Enter a valid non-negative selling price.'],
    'price negative' => ['selling_price', '-1', 'Enter a valid non-negative selling price.'],
    'price three decimals' => ['selling_price', '10.001', 'Enter a valid non-negative selling price.'],
    'price with a comma' => ['selling_price', '25,000', 'Enter a valid non-negative selling price.'],
    'price in words' => ['selling_price', 'UGX 500', 'Enter a valid non-negative selling price.'],
    'price in exponent form' => ['selling_price', '1e3', 'Enter a valid non-negative selling price.'],
    'price larger than the column' => ['selling_price', '10000000000000', 'Enter a valid non-negative selling price.'],
    'price a list' => ['selling_price', ['1'], 'Enter a valid non-negative selling price.'],
    'reorder level missing' => ['reorder_level', '', 'Enter a whole non-negative reorder level.'],
    'reorder level negative' => ['reorder_level', '-1', 'Enter a whole non-negative reorder level.'],
    'reorder level with decimals' => ['reorder_level', '1.5', 'Enter a whole non-negative reorder level.'],
    'reorder level in words' => ['reorder_level', 'ten', 'Enter a whole non-negative reorder level.'],
    'reorder level larger than the column' => ['reorder_level', '4294967296', 'Enter a whole non-negative reorder level.'],
    'reorder level a list' => ['reorder_level', ['1'], 'Enter a whole non-negative reorder level.'],
    'description 501 characters' => ['description', str_repeat('a', 501), 'Description must not exceed 500 characters.'],
    'status unknown' => ['status', 'Pending', 'Choose a valid status.'],
]);

test('boundary values are accepted: the longest texts, a free medicine and the largest price and reorder level', function () {
    addMedicine($this, [
        'name' => str_repeat('n', 180), 'generic_name' => str_repeat('g', 180), 'strength' => str_repeat('5', 80), 'description' => str_repeat('d', 500),
        'selling_price' => '0', 'reorder_level' => '0',
    ])->assertSessionHasNoErrors();
    addMedicine($this, ['name' => 'Big', 'selling_price' => '9999999999999.99', 'reorder_level' => '4294967295'])->assertSessionHasNoErrors();

    $big = Medicine::where('name', 'Big')->sole();
    expect(Medicine::count())->toBe(2)->and($big->selling_price)->toBe('9999999999999.99')->and($big->reorder_level)->toBe(4294967295);
});

test('a reorder level with leading zeros is accepted and saved as the number, but a value above the maximum is still refused', function () {
    addMedicine($this, ['name' => 'Seven', 'reorder_level' => '007'])->assertSessionHasNoErrors();
    addMedicine($this, ['name' => 'Zero', 'reorder_level' => '0000000000'])->assertSessionHasNoErrors();
    addMedicine($this, ['name' => 'Too Many', 'reorder_level' => '04294967296'])->assertSessionHasErrors(['reorder_level' => 'Enter a whole non-negative reorder level.']);

    expect(Medicine::where('name', 'Seven')->sole()->reorder_level)->toBe(7)
        ->and(Medicine::where('name', 'Zero')->sole()->reorder_level)->toBe(0)
        ->and(Medicine::where('name', 'Too Many')->exists())->toBeFalse();
});

test('the price keeps its cents exactly, with no rounding', function (string $typed, string $stored) {
    addMedicine($this, ['selling_price' => $typed])->assertSessionHasNoErrors();

    expect(Medicine::sole()->selling_price)->toBe($stored);
})->with([
    ['25000', '25000.00'],
    ['25000.5', '25000.50'],
    ['25000.05', '25000.05'],
    ['0.10', '0.10'],
    ['0.01', '0.01'],
    ['12345678901.23', '12345678901.23'],
]);

test('dosage form and unit are saved in their standard spelling whatever the case typed', function () {
    addMedicine($this, ['dosage_form' => 'sYrUp', 'unit' => 'bottle'])->assertSessionHasNoErrors();

    expect(Medicine::sole()->dosage_form)->toBe('Syrup')->and(Medicine::sole()->unit)->toBe('Bottle');
});

test('a failed add goes back to the page with the errors, the old input and the page-form marker', function () {
    $response = addMedicine($this, ['name' => '', 'strength' => '', 'generic_name' => 'Kept Generic']);

    // (assertSessionHasErrors would clear the flashed errors before the page is opened, so the page itself is the proof.)
    $response->assertRedirect(route('medicines.create'));

    $page = $this->get(route('medicines.create'))->assertOk();
    $page->assertSee('Medicine name is required.')->assertSee('Strength is required.')->assertSee('value="Kept Generic"', false)
        ->assertSee('Please correct the highlighted fields.');
    expect(Medicine::count())->toBe(0);
});

test('a successful save does not show the validation toast', function () {
    addMedicine($this);

    $this->get(route('medicines.show', Medicine::sole()))->assertDontSee('Please correct the highlighted fields.')->assertSee('Medicine added successfully.');
});

test('the add and edit pages show the four sections and the prototype hints', function () {
    $this->get(route('medicines.create'))->assertOk()
        ->assertSee('Basic Information')->assertSee('Dosage Information')->assertSee('Commercial Information')->assertSee('Additional Information')
        ->assertSee('Add Medicine')->assertSee('Select active category')->assertSee('Select dosage form')->assertSee('Select unit')->assertSee('e.g. 500 mg')
        ->assertSee('name="_page_form"', false)->assertSee('Add Medicine | ', false);

    $medicine = Medicine::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Editable']);
    $this->get(route('medicines.edit', $medicine))->assertOk()->assertSee('Save Changes')->assertSee('Edit Medicine | ', false)->assertSee('value="Editable"', false);
});

test('without an active category the form says so and the submit button is disabled', function () {
    $this->category->update(['status' => RecordStatus::Inactive]);
    $this->category->forceFill(['status' => RecordStatus::Inactive])->save();

    $html = $this->get(route('medicines.create'))->assertOk()->assertSee('No active medicine categories are available.')->getContent();

    expect($html)->toMatch('/<button class="btn btn-primary" type="submit" disabled>/');
});

test('the category choice must be an active category of the organization', function (string $kind) {
    $inactive = MedicineCategory::factory()->inactive()->create(['organization_id' => $this->organization->id]);
    $foreign = MedicineCategory::factory()->create();

    $id = $kind === 'inactive' ? $inactive->id : $foreign->id;

    addMedicine($this, ['medicine_category_id' => $id])->assertSessionHasErrors(['medicine_category_id' => 'Choose an active medicine category.']);
    expect(Medicine::count())->toBe(0);
})->with(['inactive', 'foreign']);

test('an edit may keep an inactive current category but not move to another inactive or foreign one', function () {
    $old = MedicineCategory::factory()->inactive()->create(['organization_id' => $this->organization->id, 'name' => 'Old Cat']);
    $other = MedicineCategory::factory()->inactive()->create(['organization_id' => $this->organization->id]);
    $foreign = MedicineCategory::factory()->create();
    $medicine = Medicine::factory()->create(['organization_id' => $this->organization->id, 'medicine_category_id' => $old->id]);

    // The page offers the current inactive category, labelled as in the prototype.
    $this->get(route('medicines.edit', $medicine))->assertSee('Old Cat (Inactive — current assignment)');

    $this->put(route('medicines.update', $medicine), medicinePayload($this, ['medicine_category_id' => $old->id, 'name' => 'Still Old']))->assertSessionHasNoErrors();
    expect($medicine->fresh()->name)->toBe('Still Old')->and($medicine->fresh()->medicine_category_id)->toBe($old->id);

    foreach ([$other->id, $foreign->id] as $id) {
        $this->put(route('medicines.update', $medicine), medicinePayload($this, ['medicine_category_id' => $id]))
            ->assertSessionHasErrors(['medicine_category_id' => 'Choose an active medicine category.']);
    }
    expect($medicine->fresh()->medicine_category_id)->toBe($old->id);

    // Moving to an active category works.
    $this->put(route('medicines.update', $medicine), medicinePayload($this))->assertSessionHasNoErrors();
    expect($medicine->fresh()->medicine_category_id)->toBe($this->category->id);
});

test('the edit form is prefilled with the saved values and a price of 25000.00 shows as 25000, real cents stay', function (string $stored, string $shown) {
    $medicine = Medicine::factory()->create(['organization_id' => $this->organization->id, 'selling_price' => $stored, 'reorder_level' => 0]);

    $html = $this->get(route('medicines.edit', $medicine))->assertOk()->getContent();

    expect($html)->toMatch('/name="selling_price" value="'.preg_quote($shown, '/').'"/')
        ->and($html)->toMatch('/name="reorder_level" value="0"/');
})->with([
    ['25000.00', '25000'],
    ['25000.50', '25000.50'],
    ['0.00', '0'],
]);

test('updating a medicine changes its fields and opens its details with the success toast', function () {
    $medicine = Medicine::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Old', 'selling_price' => '100.00']);

    $this->put(route('medicines.update', $medicine), medicinePayload($this, ['name' => 'New', 'selling_price' => '250.50', 'status' => 'Inactive']))
        ->assertRedirect(route('medicines.show', $medicine))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Medicine updated successfully.']);

    $fresh = $medicine->fresh();
    expect($fresh->name)->toBe('New')->and($fresh->selling_price)->toBe('250.50')->and($fresh->status)->toBe(RecordStatus::Inactive);
});

test('a failed edit goes back to the edit page with the errors and old input and changes nothing', function () {
    $medicine = Medicine::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Keep Me']);

    $this->from(route('medicines.edit', $medicine))->put(route('medicines.update', $medicine), medicinePayload($this, ['name' => 'Typed Name', 'strength' => '']))
        ->assertRedirect(route('medicines.edit', $medicine));

    $this->get(route('medicines.edit', $medicine))->assertSee('Strength is required.')->assertSee('value="Typed Name"', false)->assertSee('Please correct the highlighted fields.');
    expect($medicine->fresh()->name)->toBe('Keep Me');
});

test('another organizations medicine can not be edited or updated', function () {
    $foreign = Medicine::factory()->create(['name' => 'Foreign']);

    $this->get(route('medicines.edit', $foreign))->assertNotFound();
    $this->put(route('medicines.update', $foreign), medicinePayload($this))->assertNotFound();
    expect($foreign->fresh()->name)->toBe('Foreign');
});

test('a price change never touches the other medicines', function () {
    $mine = Medicine::factory()->create(['organization_id' => $this->organization->id, 'selling_price' => '100.00']);
    $other = Medicine::factory()->create(['organization_id' => $this->organization->id, 'selling_price' => '300.00']);

    $this->put(route('medicines.update', $mine), medicinePayload($this, ['selling_price' => '999']))->assertSessionHasNoErrors();

    expect($other->fresh()->selling_price)->toBe('300.00');
});
