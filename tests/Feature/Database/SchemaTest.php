<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('the test run is connected to the pharmacare_test database on mysql', function () {
    expect(config('database.default'))->toBe('mysql')
        ->and(DB::selectOne('select database() as name')->name)->toBe('pharmacare_test');
});

test('the l1, l2, l4, l5, l6, l7, l9, l10 and l12 business and framework tables exist', function (string $table) {
    expect(Schema::hasTable($table))->toBeTrue();
})->with(['organizations', 'branches', 'system_settings', 'roles', 'users', 'medicine_categories', 'medicines', 'suppliers', 'customers', 'purchases', 'purchase_items', 'medicine_batches', 'stock_movements', 'sales', 'sale_items', 'sale_item_batches', 'receipts', 'sessions', 'cache', 'cache_locks']);

test('tables that belong to later phases or are not approved do not exist', function (string $table) {
    expect(Schema::hasTable($table))->toBeFalse();
})->with(['password_reset_tokens', 'jobs', 'prescriptions', 'prescription_items']);

test('branches and system_settings use restrictive foreign keys to organizations', function (string $table) {
    $foreignKey = collect(Schema::getForeignKeys($table))->firstWhere('columns', ['organization_id']);

    expect($foreignKey['foreign_table'])->toBe('organizations')
        ->and($foreignKey['on_delete'])->toBe('restrict');
})->with(['branches', 'system_settings']);

test('users use restrictive foreign keys to organizations, branches and roles', function () {
    $foreignKeys = collect(Schema::getForeignKeys('users'));

    foreach (['organization_id' => 'organizations', 'branch_id' => 'branches', 'role_id' => 'roles'] as $column => $table) {
        $foreignKey = $foreignKeys->firstWhere('columns', [$column]);

        expect($foreignKey['foreign_table'])->toBe($table)
            ->and($foreignKey['on_delete'])->toBe('restrict');
    }
});

test('medicine_categories uses a restrictive foreign key, a status index and a name unique per organization', function () {
    $foreignKey = collect(Schema::getForeignKeys('medicine_categories'))->firstWhere('columns', ['organization_id']);
    $indexes = collect(Schema::getIndexes('medicine_categories'));

    expect($foreignKey['foreign_table'])->toBe('organizations')
        ->and($foreignKey['on_delete'])->toBe('restrict')
        ->and($indexes->contains(fn (array $index) => $index['columns'] === ['organization_id', 'name'] && $index['unique']))->toBeTrue()
        ->and($indexes->contains(fn (array $index) => $index['columns'] === ['status'] && ! $index['unique']))->toBeTrue();
});

test('medicine_categories has exactly the approved columns', function () {
    expect(Schema::getColumnListing('medicine_categories'))->toBe(['id', 'organization_id', 'name', 'description', 'status', 'created_at', 'updated_at']);
});

test('medicines has exactly the approved columns, none for stock, batches, expiry or cost', function () {
    expect(Schema::getColumnListing('medicines'))->toBe(['id', 'organization_id', 'medicine_category_id', 'name', 'generic_name', 'dosage_form', 'strength', 'unit', 'selling_price', 'reorder_level', 'description', 'status', 'created_at', 'updated_at']);
});

test('medicines uses restrictive foreign keys to organizations and medicine_categories', function (string $column, string $table) {
    $foreignKey = collect(Schema::getForeignKeys('medicines'))->firstWhere('columns', [$column]);

    expect($foreignKey['foreign_table'])->toBe($table)->and($foreignKey['on_delete'])->toBe('restrict');
})->with([['organization_id', 'organizations'], ['medicine_category_id', 'medicine_categories']]);

test('medicines has the indexes the design names and no unique index', function () {
    $indexes = collect(Schema::getIndexes('medicines'));

    foreach (['organization_id', 'medicine_category_id', 'name', 'generic_name', 'status'] as $column) {
        expect($indexes->contains(fn (array $index) => $index['columns'][0] === $column))->toBeTrue("no index starts with {$column}");
    }
    // Duplicates are decided by validation under a lock, never by an index (the primary key is the only unique one).
    expect($indexes->filter(fn (array $index) => $index['unique'] && ! $index['primary'])->count())->toBe(0);
});

test('selling_price is DECIMAL(15,2), reorder_level an unsigned integer and dosage form and strength are nullable', function () {
    $columns = collect(Schema::getColumns('medicines'))->keyBy('name');

    expect($columns['selling_price']['type'])->toBe('decimal(15,2)')
        ->and($columns['reorder_level']['type'])->toContain('unsigned')
        ->and($columns['dosage_form']['nullable'])->toBeTrue()
        ->and($columns['strength']['nullable'])->toBeTrue()
        ->and($columns['unit']['nullable'])->toBeFalse();
});

test('suppliers has exactly the approved columns', function () {
    expect(Schema::getColumnListing('suppliers'))->toBe(['id', 'organization_id', 'name', 'contact_person', 'phone', 'email', 'address', 'notes', 'status', 'created_at', 'updated_at']);
});

test('suppliers uses a restrictive foreign key to organizations and has the indexes the design names but no unique index', function () {
    $foreignKey = collect(Schema::getForeignKeys('suppliers'))->firstWhere('columns', ['organization_id']);
    $indexes = collect(Schema::getIndexes('suppliers'));

    expect($foreignKey['foreign_table'])->toBe('organizations')->and($foreignKey['on_delete'])->toBe('restrict');

    foreach (['organization_id', 'name', 'status'] as $column) {
        expect($indexes->contains(fn (array $index) => $index['columns'][0] === $column))->toBeTrue("no index starts with {$column}");
    }
    // Duplicates are decided by validation under a lock, never by an index (the primary key is the only unique one).
    expect($indexes->filter(fn (array $index) => $index['unique'] && ! $index['primary'])->count())->toBe(0);
});

test('supplier column sizes follow the design', function () {
    $columns = collect(Schema::getColumns('suppliers'))->keyBy('name');

    expect($columns['name']['type'])->toBe('varchar(180)')
        ->and($columns['contact_person']['type'])->toBe('varchar(150)')
        ->and($columns['phone']['type'])->toBe('varchar(30)')
        ->and($columns['email']['type'])->toBe('varchar(150)')
        ->and($columns['address']['type'])->toBe('text')
        ->and($columns['name']['nullable'])->toBeFalse()
        ->and($columns['phone']['nullable'])->toBeTrue();
});

test('customers has exactly the approved columns', function () {
    expect(Schema::getColumnListing('customers'))->toBe(['id', 'organization_id', 'name', 'phone', 'email', 'address', 'notes', 'status', 'created_at', 'updated_at']);
});

test('customers uses a restrictive foreign key to organizations and has the indexes the design names but no unique index', function () {
    $foreignKey = collect(Schema::getForeignKeys('customers'))->firstWhere('columns', ['organization_id']);
    $indexes = collect(Schema::getIndexes('customers'));

    expect($foreignKey['foreign_table'])->toBe('organizations')->and($foreignKey['on_delete'])->toBe('restrict');

    foreach (['organization_id', 'name', 'phone', 'status'] as $column) {
        expect($indexes->contains(fn (array $index) => $index['columns'][0] === $column))->toBeTrue("no index starts with {$column}");
    }
    // Two customers may share a name, phone or email, so the primary key is the only unique index.
    expect($indexes->filter(fn (array $index) => $index['unique'] && ! $index['primary'])->count())->toBe(0);
});

test('customer column sizes follow the design', function () {
    $columns = collect(Schema::getColumns('customers'))->keyBy('name');

    expect($columns['name']['type'])->toBe('varchar(150)')
        ->and($columns['phone']['type'])->toBe('varchar(30)')
        ->and($columns['email']['type'])->toBe('varchar(150)')
        ->and($columns['address']['type'])->toBe('text')
        ->and($columns['notes']['type'])->toBe('text')
        ->and($columns['name']['nullable'])->toBeFalse()
        ->and($columns['phone']['nullable'])->toBeTrue()
        ->and($columns['notes']['nullable'])->toBeTrue();
});
