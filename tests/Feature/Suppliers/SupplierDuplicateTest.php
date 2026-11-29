<?php

use App\Enums\RecordStatus;
use App\Models\Organization;
use App\Models\Supplier;
use App\Services\SupplierService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

const SUPPLIER_DUPLICATE = 'A supplier with this name already exists.';

beforeEach(function () {
    [$this->user, $this->organization] = signedInAs('admin');
    $this->existing = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Acme Pharma']);
});

function tryAddingSupplier(object $test, array $overrides)
{
    return $test->from(route('suppliers.index'))->post(route('suppliers.store'), supplierPayload($overrides));
}

/** @return array{name: string, contact_person: ?string, phone: ?string, email: ?string, address: ?string, notes: ?string} */
function supplierValues(string $name): array
{
    return ['name' => $name, 'contact_person' => null, 'phone' => null, 'email' => null, 'address' => null, 'notes' => null];
}

test('the same name is a duplicate whatever the case, accents or spacing', function (string $name) {
    tryAddingSupplier($this, ['name' => $name])->assertSessionHasErrors(['name' => SUPPLIER_DUPLICATE]);

    expect(Supplier::count())->toBe(1);
})->with([
    'same' => ['Acme Pharma'],
    'other case' => ['ACME pharma'],
    'repeated spaces' => ['  Acme    Pharma '],
    'a non-breaking space' => ["Acme\u{00A0}Pharma"],
    'a tab' => ["Acme\tPharma"],
]);

test('accents are ignored as they are for category and medicine names', function () {
    $this->existing->update(['name' => 'Café Pharma']);

    tryAddingSupplier($this, ['name' => 'Cafe Pharma'])->assertSessionHasErrors(['name' => SUPPLIER_DUPLICATE]);
});

test('an inactive supplier still counts as a duplicate', function () {
    $this->existing->forceFill(['status' => RecordStatus::Inactive])->save();

    tryAddingSupplier($this, ['name' => 'Acme Pharma'])->assertSessionHasErrors(['name' => SUPPLIER_DUPLICATE]);
    tryAddingSupplier($this, ['name' => 'Acme Pharma', 'status' => 'Inactive'])->assertSessionHasErrors(['name' => SUPPLIER_DUPLICATE]);
});

test('a different name is allowed even when everything else is the same', function () {
    tryAddingSupplier($this, ['name' => 'Acme Pharma Two', 'phone' => $this->existing->phone, 'email' => $this->existing->email])->assertSessionHasNoErrors();

    expect(Supplier::count())->toBe(2);
});

test('the same name in another organization is allowed', function () {
    $other = Organization::factory()->create();
    Supplier::factory()->create(['organization_id' => $other->id, 'name' => 'Brand New']);

    tryAddingSupplier($this, ['name' => 'Brand New'])->assertSessionHasNoErrors();

    expect(Supplier::forOrganization($this->organization->id)->count())->toBe(2);
});

test('editing ignores the record itself but not another one', function () {
    $second = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Other One']);

    // Saving the supplier unchanged (only the phone differs) is not a duplicate of itself, whatever the case typed.
    $this->put(route('suppliers.update', $this->existing), supplierPayload(['name' => 'ACME PHARMA', 'phone' => '0700 111 222']))->assertSessionHasNoErrors();
    expect($this->existing->fresh()->phone)->toBe('0700 111 222')->and($this->existing->fresh()->name)->toBe('ACME PHARMA');

    // The second supplier can not become a copy of the first.
    $this->put(route('suppliers.update', $second), supplierPayload(['name' => 'acme pharma']))->assertSessionHasErrors(['name' => SUPPLIER_DUPLICATE]);
    expect($second->fresh()->name)->toBe('Other One');
});

test('a duplicate that appears after the form was validated is refused under the lock, not saved', function () {
    $service = app(SupplierService::class);

    // The first request committed between the second one's validation and its save.
    $service->create($this->organization->id, supplierValues('Raced Supplier'), RecordStatus::Active);

    expect(fn () => $service->create($this->organization->id, supplierValues('RACED supplier'), RecordStatus::Active))
        ->toThrow(ValidationException::class, SUPPLIER_DUPLICATE);
    expect(Supplier::where('name', 'like', 'raced%')->count())->toBe(1);
});

test('an edit that would collide with a supplier saved in the meantime is refused under the lock', function () {
    $service = app(SupplierService::class);
    $second = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Second']);

    expect(fn () => $service->update($second, supplierValues('Acme Pharma'), RecordStatus::Active))->toThrow(ValidationException::class, SUPPLIER_DUPLICATE);
    expect($second->fresh()->name)->toBe('Second');
});

test('the service edit applies to the saved row and can change the status', function () {
    $service = app(SupplierService::class);

    // The row in memory is stale: another request already changed its notes.
    $stale = Supplier::find($this->existing->id);
    Supplier::whereKey($this->existing->id)->update(['notes' => 'changed elsewhere']);

    $saved = $service->update($stale, [...supplierValues('Acme Pharma'), 'phone' => '0700 123 456'], RecordStatus::Inactive);

    expect($saved->fresh())->phone->toBe('0700 123 456')->status->toBe(RecordStatus::Inactive)->notes->toBeNull();
});

test('the service takes the organization row lock before it checks anything else', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    app(SupplierService::class)->create($this->organization->id, supplierValues('Lock First'), RecordStatus::Active);

    $inTransaction = array_values(array_filter($queries, fn (string $sql) => ! str_starts_with($sql, 'savepoint') && ! str_starts_with($sql, 'release savepoint')));
    expect($inTransaction[0])->toContain('from `organizations`')->toContain('for update')
        ->and($inTransaction[1])->toContain('from `suppliers`');
});

test('the service edit also takes the lock first', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    app(SupplierService::class)->update($this->existing, supplierValues('Acme Pharma'), RecordStatus::Active);

    $inTransaction = array_values(array_filter($queries, fn (string $sql) => ! str_starts_with($sql, 'savepoint') && ! str_starts_with($sql, 'release savepoint')));
    expect($inTransaction[0])->toContain('from `organizations`')->toContain('for update');
});

test('the lock is only the organizations own row: another organization is not blocked by it', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = [$query->sql, $query->bindings];
    });

    app(SupplierService::class)->create($this->organization->id, supplierValues('Scoped Lock'), RecordStatus::Active);

    expect($queries[0][0])->toContain('for update')->and($queries[0][1])->toBe([$this->organization->id]);
});
