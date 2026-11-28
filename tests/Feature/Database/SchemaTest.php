<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('the test run is connected to the pharmacare_test database on mysql', function () {
    expect(config('database.default'))->toBe('mysql')
        ->and(DB::selectOne('select database() as name')->name)->toBe('pharmacare_test');
});

test('the l1, l2 and l4 business and framework tables exist', function (string $table) {
    expect(Schema::hasTable($table))->toBeTrue();
})->with(['organizations', 'branches', 'system_settings', 'roles', 'users', 'medicine_categories', 'sessions', 'cache', 'cache_locks']);

test('tables that belong to later phases or are not approved do not exist', function (string $table) {
    expect(Schema::hasTable($table))->toBeFalse();
})->with(['password_reset_tokens', 'jobs', 'medicines', 'medicine_batches', 'suppliers', 'customers', 'purchases', 'sales', 'prescriptions']);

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
