<?php

use App\Enums\RecordStatus;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\Organization;
use App\Services\MedicineService;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    [$this->user, $this->organization] = signedInAs('admin');
    $this->category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id]);
    $this->existing = Medicine::factory()->create([
        'organization_id' => $this->organization->id, 'medicine_category_id' => $this->category->id,
        'name' => 'Panadol Extra', 'strength' => '500 mg', 'dosage_form' => 'Tablet',
    ]);
});

function tryAdding(object $test, array $overrides)
{
    return $test->from(route('medicines.create'))->post(route('medicines.store'), [
        'name' => 'Panadol Extra', 'generic_name' => null, 'medicine_category_id' => $test->category->id, 'dosage_form' => 'Tablet', 'strength' => '500 mg',
        'unit' => 'Tablet', 'selling_price' => '1000', 'reorder_level' => '5', 'description' => null, 'status' => 'Active', ...$overrides,
    ]);
}

const DUPLICATE = 'A medicine with this name, strength and dosage form already exists.';

test('the same name, strength and dosage form is a duplicate whatever the case, accents or spacing', function (string $name, string $strength) {
    tryAdding($this, ['name' => $name, 'strength' => $strength])->assertSessionHasErrors(['name' => DUPLICATE]);

    expect(Medicine::count())->toBe(1);
})->with([
    'same' => ['Panadol Extra', '500 mg'],
    'other case' => ['PANADOL extra', '500 MG'],
    'repeated spaces' => ['  Panadol    Extra ', '500   mg'],
    'a non-breaking space' => ["Panadol\u{00A0}Extra", "500\u{00A0}mg"],
]);

test('accents are ignored as they are for category names', function () {
    $this->existing->update(['name' => 'Café Tonic']);

    tryAdding($this, ['name' => 'Cafe Tonic'])->assertSessionHasErrors(['name' => DUPLICATE]);
});

test('an inactive medicine still counts as a duplicate', function () {
    $this->existing->forceFill(['status' => 'Inactive'])->save();

    tryAdding($this, [])->assertSessionHasErrors(['name' => DUPLICATE]);
});

test('the same name with another strength or another dosage form is allowed', function () {
    tryAdding($this, ['strength' => '250 mg'])->assertSessionHasNoErrors();
    tryAdding($this, ['dosage_form' => 'Syrup'])->assertSessionHasNoErrors();

    expect(Medicine::count())->toBe(3);
});

test('the same medicine in another organization is allowed', function () {
    $other = Organization::factory()->create();
    $otherCategory = MedicineCategory::factory()->create(['organization_id' => $other->id]);
    Medicine::factory()->create(['organization_id' => $other->id, 'medicine_category_id' => $otherCategory->id, 'name' => 'Brand New', 'strength' => '5 mg', 'dosage_form' => 'Tablet']);

    tryAdding($this, ['name' => 'Brand New', 'strength' => '5 mg'])->assertSessionHasNoErrors();

    expect(Medicine::forOrganization($this->organization->id)->count())->toBe(2);
});

test('editing ignores the record itself but not another one', function () {
    $second = Medicine::factory()->create(['organization_id' => $this->organization->id, 'medicine_category_id' => $this->category->id, 'name' => 'Other One', 'strength' => '1 mg', 'dosage_form' => 'Tablet']);
    $payload = ['name' => 'Panadol Extra', 'generic_name' => null, 'medicine_category_id' => $this->category->id, 'dosage_form' => 'Tablet', 'strength' => '500 mg',
        'unit' => 'Tablet', 'selling_price' => '2000', 'reorder_level' => '5', 'description' => null, 'status' => 'Active'];

    // Saving the medicine unchanged (only the price differs) is not a duplicate of itself.
    $this->put(route('medicines.update', $this->existing), $payload)->assertSessionHasNoErrors();
    expect($this->existing->fresh()->selling_price)->toBe('2000.00');

    // The second medicine can not become a copy of the first.
    $this->put(route('medicines.update', $second), $payload)->assertSessionHasErrors(['name' => DUPLICATE]);
    expect($second->fresh()->name)->toBe('Other One');
});

test('a duplicate that appears after the form was validated is refused under the lock, not saved', function () {
    $service = app(MedicineService::class);
    $values = ['name' => 'Raced Medicine', 'generic_name' => null, 'dosage_form' => 'Tablet', 'strength' => '5 mg', 'unit' => 'Tablet', 'selling_price' => '10', 'reorder_level' => 1, 'description' => null];

    // The first request committed between the second one's validation and its save.
    $service->create($this->organization->id, $this->category->id, $values, RecordStatus::Active);

    expect(fn () => $service->create($this->organization->id, $this->category->id, [...$values, 'name' => 'RACED medicine'], RecordStatus::Active))
        ->toThrow(ValidationException::class, DUPLICATE);
    expect(Medicine::where('strength', '5 mg')->count())->toBe(1);
});

test('an edit that would collide with a medicine saved in the meantime is refused under the lock', function () {
    $service = app(MedicineService::class);
    $second = Medicine::factory()->create(['organization_id' => $this->organization->id, 'medicine_category_id' => $this->category->id, 'name' => 'Second', 'strength' => '1 mg', 'dosage_form' => 'Tablet']);
    $values = ['name' => 'Panadol Extra', 'generic_name' => null, 'dosage_form' => 'Tablet', 'strength' => '500 mg', 'unit' => 'Tablet', 'selling_price' => '10', 'reorder_level' => 1, 'description' => null];

    expect(fn () => $service->update($second, $this->category->id, $values, null))->toThrow(ValidationException::class, DUPLICATE);
    expect($second->fresh()->name)->toBe('Second');
});

test('a category deactivated after the form was validated is refused under the lock', function () {
    $service = app(MedicineService::class);
    $this->category->forceFill(['status' => 'Inactive'])->save();
    $values = ['name' => 'Late', 'generic_name' => null, 'dosage_form' => 'Tablet', 'strength' => '5 mg', 'unit' => 'Tablet', 'selling_price' => '10', 'reorder_level' => 1, 'description' => null];

    expect(fn () => $service->create($this->organization->id, $this->category->id, $values, RecordStatus::Active))
        ->toThrow(ValidationException::class, 'Choose an active medicine category.');
});

test('the service takes the organization row lock before it checks anything else', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });
    $values = ['name' => 'Lock First', 'generic_name' => null, 'dosage_form' => 'Tablet', 'strength' => '5 mg', 'unit' => 'Tablet', 'selling_price' => '10', 'reorder_level' => 1, 'description' => null];

    app(MedicineService::class)->create($this->organization->id, $this->category->id, $values, RecordStatus::Active);

    $inTransaction = array_values(array_filter($queries, fn (string $sql) => ! str_starts_with($sql, 'savepoint') && ! str_starts_with($sql, 'release savepoint')));
    expect($inTransaction[0])->toContain('from `organizations`')->toContain('for update')
        ->and($inTransaction[1])->toContain('from `medicines`');
});
